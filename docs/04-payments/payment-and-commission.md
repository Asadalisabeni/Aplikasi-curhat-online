# Payment & Commission Architecture

## 1. Prinsip ✅
1. Backend adalah sumber kebenaran; app tidak pernah menentukan harga/komisi.
2. Integer minor unit; tidak ada float.
3. Ledger double-entry immutable; koreksi via reversal/adjustment.
4. Idempotensi di setiap operasi yang memindahkan uang.
5. Tidak menyimpan PAN/CVV — kartu ditokenisasi oleh gateway (SAQ-A scope 💡).
6. Tidak membangun uang elektronik sendiri. Dana klien diterima melalui gateway berizin (PJP berizin BI ⚖️).

## 2. Abstraksi gateway

```php
interface PaymentGateway {
    public function createCharge(ChargeRequest $r): ChargeResult;      // VA/QRIS/e-wallet/kartu
    public function fetchStatus(string $gatewayRef): PaymentStatus;
    public function refund(RefundRequest $r): RefundResult;
    public function verifyWebhook(Request $raw): VerifiedEvent;          // throw jika signature invalid
    public function supportedMethods(Country $c, Currency $cur): array;
}
interface PayoutGateway {
    public function createPayout(PayoutRequest $r): PayoutResult;
    public function fetchPayoutStatus(string $ref): PayoutStatus;
}
```
Adapter: `XenditGateway`, `MidtransGateway` (pilih satu untuk MVP ❓ D-13), `ManualPayoutGateway` (finance transfer manual + unggah bukti), nanti adapter internasional. Routing metode → gateway dikonfigurasi per negara di admin.

Kriteria pemilihan gateway Indonesia: izin BI, dukungan VA/QRIS/GoPay/OVO/DANA/ShopeePay/kartu, API disbursement, sandbox, kualitas webhook, biaya (minta penawaran tertulis), settlement time, dukungan multi-negara SEA.

## 3. State machine

**Order / pembayaran**
```
created → pending_payment → paid → (settled)
                 ↘ expired | failed
paid → partially_refunded | refunded
paid → disputed → (won → paid) | (lost → charged_back)
```
**Appointment**
```
held → pending_payment → confirmed → in_progress → completed
  ↘ expired     ↘ cancelled_by_client | cancelled_by_professional | rejected | no_show_client | no_show_professional
```
Transisi hanya melalui service state machine (kelas tunggal per entitas) yang menulis status_history + audit.

## 4. Perhitungan komisi ✅

```
commission_bps  = rule aktif (default 1000)
platform_fee    = round_half_up(gross * commission_bps / 10000)
professional    = gross - platform_fee        # selalu menjumlah persis ke gross
```
- Pembulatan diterapkan di **satu** tempat (`Money::percentage()`), dipakai backend, dashboard, laporan. ✅ Konsisten.
- Pembulatan mengikuti exponent mata uang (IDR 0 desimal praktis, USD 2, JPY 0).
- Contoh: gross Rp100.000 → platform Rp10.000, profesional Rp90.000. ✅
- Contoh pembulatan: gross Rp99.995 → platform Rp10.000 (9.999,5 dibulatkan), profesional Rp89.995.
- Fee gateway & pajak diterapkan sebagai baris terpisah, tidak mengubah rumus dasar. Fee gateway mengikuti D-05 (✅ hibrida): `fee_bearer` dikonfigurasi per metode per negara. Jika `client`, `client_fee_minor` ditambahkan ke total yang dibayar klien dan tampil sebelum konfirmasi; jika `platform`, fee dibebankan ke akun 5100. Pajak menunggu D-06.

Test wajib: property-based test (`platform + professional == gross` untuk ribuan nilai acak), test tiap mata uang, test aturan komisi berganti di tengah hari (snapshot tetap).

## 5. Bagan akun ledger (per mata uang)

| Kode | Akun | Normal |
|---|---|---|
| 1100 | Gateway clearing (piutang dari gateway) | Debit |
| 1200 | Bank operasional platform | Debit |
| 2100 | Utang ke profesional — pending (per profesional) | Kredit |
| 2110 | Utang ke profesional — available | Kredit |
| 2120 | Utang ke profesional — reserved (withdrawal berjalan) | Kredit |
| 2200 | Utang refund ke klien | Kredit |
| 2300 | Utang pajak | Kredit |
| 4100 | Pendapatan komisi platform | Kredit |
| 4200 | Pendapatan fee layanan klien (bila Opsi B) | Kredit |
| 5100 | Beban fee gateway | Debit |
| 5200 | Beban chargeback/kerugian | Debit |

### Contoh jurnal (Opsi A, Rp100.000, fee VA Rp4.000, tanpa pajak)
| Kejadian | Debit | Kredit |
|---|---|---|
| Pembayaran sukses | 1100 Gateway clearing 96.000 · 5100 Fee gateway 4.000 | 2100 Profesional pending 90.000 · 4100 Komisi 10.000 |
| Sesi selesai + masa sengketa lewat | 2100 pending 90.000 | 2110 available 90.000 |
| Settlement gateway masuk bank | 1200 Bank 96.000 | 1100 Clearing 96.000 |
| Withdrawal diajukan | 2110 available 90.000 | 2120 reserved 90.000 |
| Payout sukses | 2120 reserved 90.000 | 1200 Bank 90.000 |
| Refund penuh sebelum sesi | 2100 pending 90.000 · 4100 Komisi 10.000 | 2200 Utang refund 100.000 → saat refund berhasil: D 2200 / K 1200 |

> Pengakuan pendapatan (kapan komisi diakui sebagai pendapatan secara akuntansi) ❓ dikonfirmasi akuntan; struktur ledger mendukung pengakuan saat pembayaran atau saat sesi selesai.

## 6. Keamanan pembayaran ✅
| Kontrol | Implementasi |
|---|---|
| Signed webhook | Verifikasi signature/token gateway; tolak & alert bila gagal |
| Re-fetch | Status final selalu dikonfirmasi via API gateway |
| Idempotensi | `Idempotency-Key` + unique `gateway_ref` + unique `(gateway,event_id)` |
| Cegah pembayaran ganda | Satu order hanya boleh punya satu payment `paid`; payment kedua yang sukses → auto-refund + alert |
| Timeout | Hold slot 10 menit; instruksi bayar kedaluwarsa sesuai metode (mis. VA 30–60 menit, dikonfigurasi) |
| Rekonsiliasi | Job harian: laporan settlement gateway vs `payment_transactions` vs ledger; selisih → tiket finance |
| Failed handling | Retry dengan backoff untuk panggilan keluar; dead-letter queue; dashboard kegagalan |
| Chargeback | Webhook dispute → order `disputed`, dana profesional terkait ditahan (reserved) → keputusan |
| Payout | Four-eyes di atas ambang ❓; cek nama pemilik rekening (account validation API bila tersedia); cooling-off 24 jam setelah ganti rekening |

## 7. Wallet / kredit prabayar (G) ✅
Tidak diaktifkan di MVP. Jalur yang direkomendasikan bila dibutuhkan:
1. **Paket sesi** (mis. beli 4 sesi dengan profesional X) diperlakukan sebagai pembayaran di muka atas jasa tertentu, dengan kebijakan refund jelas — kemungkinan tidak termasuk uang elektronik, tetapi ⚖️ wajib kajian.
2. Wallet nilai uang (top-up bebas) **hanya** melalui mitra penerbit uang elektronik berizin (white-label/embedded), bukan disimpan sendiri.
Pertanyaan hukum terbuka: batas closed-loop, perlakuan saldo kedaluwarsa, saldo tak terpakai, refund, pajak.

## 8. Withdrawal ✅
Referensi `WD-YYYYMM-XXXXXX`; status Requested → Under Review → Approved → Processing → Completed | Rejected; tiap transisi tercatat (aktor, waktu, alasan). Minimum, fee, dan jadwal dari `system_settings` per negara.

## 9. Laporan keuangan
Daily/monthly/annual revenue, komisi, pendapatan profesional, refund rate, chargeback, payment success rate, withdrawal report — semua dihitung **dari ledger**, bukan dari tabel operasional, sehingga konsisten. Ekspor CSV/XLSX sesuai permission, setiap ekspor diaudit.
