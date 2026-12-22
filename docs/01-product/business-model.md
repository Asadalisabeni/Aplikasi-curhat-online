# Business Model Specification

Versi 0.1 · 22 Des 2026

## 1. Model

Marketplace dua sisi. Platform memfasilitasi penemuan, booking, pembayaran, dan ruang konsultasi; layanan profesional diberikan oleh profesional terverifikasi. ✅

## 2. Aliran pendapatan

| Aliran | Status |
|---|---|
| Komisi per konsultasi (default 10%) | ✅ inti |
| Subscription & paket konsultasi | ✅ disiapkan infrastrukturnya; aktivasi setelah kajian hukum ❓ |
| B2B (program kesejahteraan karyawan/kampus) | 💡 peluang fase lanjut, tidak dibangun sekarang |
| Iklan | 💡 **tidak direkomendasikan** — bertentangan dengan kepercayaan & privasi data kesehatan |

## 3. Komisi ✅

- Default: platform 10%, profesional 90%.
- Disimpan sebagai **basis points** (bps) di tabel `commission_rules` (1000 bps = 10%), dapat di-scope per negara, kategori profesional, atau profesional tertentu, dengan `effective_from`/`effective_to`.
- Aturan yang berlaku **dibekukan (snapshot)** ke setiap order saat checkout. Perubahan komisi tidak berlaku surut.
- Tidak di-hard-code. Perubahan butuh role Super Admin atau Finance Admin + approval kedua (four-eyes) 💡, tercatat di audit log.

## 4. Komponen biaya & siapa yang menanggung — ✅ DIPUTUSKAN (D-05, [DL-002](../00-decisions/decision-log.md#dl-002))

**Keputusan 22 Des 2026: hibrida.** Platform menanggung fee QRIS & VA (Opsi A). Klien menanggung fee kartu & metode internasional (Opsi B), ditampilkan sebelum konfirmasi. E-wallet menunggu D-21. Profesional selalu menerima 90% dari harga konsultasi. Analisis opsi di bawah dipertahankan sebagai latar belakang keputusan.

Master prompt mewajibkan penentuan eksplisit. Tiga opsi, contoh harga Rp100.000, biaya VA Rp4.000 (🔶 angka ilustrasi, lihat [sources](../research/sources.md)):

| | Opsi A — platform menanggung fee gateway | Opsi B — klien membayar fee layanan | Opsi C — fee dibagi proporsional |
|---|---|---|---|
| Klien membayar | Rp100.000 | Rp104.000 (fee terlihat sebelum konfirmasi) | Rp100.000 |
| Profesional menerima | Rp90.000 | Rp90.000 | Rp90.000 − 90% × 4.000 = Rp86.400 |
| Platform bruto | Rp10.000 | Rp10.000 | Rp10.000 − 400 = Rp9.600 |
| Fee gateway | −Rp4.000 dari platform → **Rp6.000** neto | dibayar klien → platform neto Rp10.000 | sudah dipotong |
| Kesan | Paling sederhana bagi klien & profesional; margin tipis untuk harga rendah | Transparan, margin aman; harga "terasa" lebih mahal | Adil secara matematis; sulit dijelaskan ke profesional |

**Rekomendasi 💡:** Opsi A untuk metode murah (QRIS, VA) dan **Opsi B hanya untuk metode mahal** (kartu kredit, internasional) dengan fee ditampilkan jelas di layar ringkasan pembayaran. Alternatif paling sederhana: Opsi A untuk semua metode dengan harga minimum konsultasi yang menjaga margin positif.

### Pajak ⚖️ ❓ (D-06)
Belum ditentukan dan **tidak boleh diasumsikan**. Pertanyaan untuk konsultan pajak:
1. Apakah PPN dikenakan atas komisi platform saja atau atas nilai jasa penuh?
2. Apakah platform wajib memotong/memungut PPh atas penghasilan profesional?
3. Perlakuan pajak untuk profesional lintas negara.
Desain sistem: komponen pajak dihitung oleh `TaxPolicy` per negara yang dapat dikonfigurasi, dengan baris pajak terpisah di ledger dan di rincian harga.

## 5. Harga
- Profesional menetapkan harga per metode & durasi (mis. chat 45 mnt, video 50 mnt).
- Admin menetapkan rentang min–maks per negara & kategori. 💡
- Mata uang = mata uang negara layanan; disimpan dalam **minor unit (integer)** + kode ISO 4217.
- Seluruh komponen (harga, fee, pajak, diskon) tampil sebelum konfirmasi. ✅

## 6. Settlement profesional 💡
| Tahap | Kondisi |
|---|---|
| `pending` | Pembayaran sukses, sesi belum selesai |
| `held` | Sesi selesai; masa sengketa **3 hari** (✅ D-16, dapat dikonfigurasi) |
| `available` | Lewat masa sengketa tanpa komplain |
| `withdrawn` | Masuk withdrawal yang selesai |

Minimum withdrawal, fee withdrawal, jadwal settlement: dapat dikonfigurasi admin. ✅ Nilai awal ❓.

## 7. Refund & pembatalan (usulan awal, ❓ D-07)
| Kejadian | Usulan |
|---|---|
| Klien batal ≥ 24 jam sebelum | Refund 100% |
| Klien batal < 24 jam | Refund 50% (profesional menerima bagian sesuai kebijakan) |
| Klien tidak hadir | Tidak ada refund |
| Profesional batal / tidak hadir | Refund 100% + catatan performa profesional |
| Kegagalan teknis terverifikasi | Jadwal ulang gratis atau refund 100% |
| Sesi dihentikan karena krisis | Tidak boleh ada penalti bagi klien |

Biaya gateway yang tidak dikembalikan oleh gateway pada refund ditanggung platform (💡 agar klien tidak dirugikan).

## 8. Unit economics (ilustrasi, bukan proyeksi)
Rata-rata harga Rp150.000, 10% komisi = Rp15.000; fee gateway rata-rata Rp3.000; biaya infra+A/V per sesi ± Rp2.000–4.000 (🔶 lihat cost estimate). Kontribusi per sesi ≈ Rp8.000–10.000 sebelum biaya tim, support, dan pemasaran. Implikasi: model 10% membutuhkan volume besar; ❓ PO perlu menimbang komisi berbeda per negara atau aliran pendapatan tambahan.
