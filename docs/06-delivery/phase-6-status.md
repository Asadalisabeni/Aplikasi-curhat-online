# Phase 6 — Payment: Status

Tanggal: 23 Des 2026. **Backend Phase 6 selesai dan teruji lokal dengan gateway *fake*. Phase 6 belum lulus exit gate:** rekonsiliasi di **sandbox** Xendit (0 selisih) belum dijalankan karena belum ada akun/kunci sandbox. Pembayaran **tidak boleh** dibuka untuk uang sungguhan.

Keputusan yang dipakai: [DL-005](../00-decisions/decision-log.md) (Xendit Payment Sessions; kebijakan refund §7 sebagai setting; withdrawal minimum Rp100.000, 1× per 7 hari, payout manual).

## Selesai & terverifikasi lokal
Diuji di **SQLite dan PostgreSQL 17**. Hasil terakhir: **233 test; PostgreSQL 232 lulus / 1 skip, SQLite 229 lulus / 4 skip** (skip = test khusus PostgreSQL). PHPStan level 6: 0 error. Pint bersih. OpenAPI diekspor ulang (8 path baru).

| Area | Isi |
|---|---|
| Modul `Ledger` | Double-entry, satu mata uang per jurnal, unit minor ISO 4217. Idempoten per kunci; tidak ada update/delete (model + trigger PostgreSQL, termasuk TRUNCATE); trigger *deferred* menolak jurnal tidak seimbang saat commit; koreksi hanya lewat jurnal pembalik. Bagan akun: 1100 kliring gateway, 1200 bank, 2100/2110/2120 saldo profesional pending/tersedia/dicadangkan, 2200 utang refund, 4100 komisi, 5100 biaya gateway |
| Checkout | `POST /appointments/{id}/checkout` (Idempotency-Key): harga & komisi hanya dari server, snapshot aturan komisi ke order, janji → `pending_payment`, sesi pembayaran 15 menit. Membuka ulang memakai sesi yang sama. Tanpa aturan komisi yang disetujui → 503 (*fail closed*). Deskripsi pembayaran netral ("Pembayaran layanan"), tanpa informasi kesehatan |
| Konfirmasi pembayaran | Webhook Xendit diverifikasi token (`x-callback-token`, constant-time), didedup per event, dan **status selalu diambil ulang dari API** (body webhook tidak pernah dipercaya). Scheduler menyinkronkan pembayaran yang tertinggal webhook. Lunas → jurnal 90/10 → janji `confirmed`. Pembayaran ganda atau terlambat (slot sudah dilepas) otomatis di-refund penuh |
| Komisi | `bps` bilangan bulat, pembulatan *half-up* pada bagian platform; bagian profesional = bruto − platform (selalu pas). Aturan per negara/kategori dengan tanggal berlaku; perubahan wajib diusulkan finance dan disetujui super admin lain (four-eyes) |
| Refund | Kebijakan §7 dari setting: batal ≥24 jam → 100 %, <24 jam → 50 % (sisanya tetap dibagi 90:10), profesional/platform batal → 100 %. Dikirim ke gateway lewat outbox; metode yang tidak bisa di-refund via API (mis. VA) masuk antrean **transfer manual** yang diselesaikan finance dengan nomor referensi bank. Tidak bisa melebihi yang dibayar |
| Pendapatan profesional | Pending sampai sesi selesai + masa sengketa 3 hari (setting), lalu tersedia. Sesi yang diakhiri karena alasan keselamatan **ditahan** untuk ditinjau finance |
| Withdrawal | Rekening pencairan terenkripsi (key ring `finance`), hanya 4 digit terakhir yang tampil di API; masa tunggu 24 jam setelah rekening diubah; minimum Rp100.000; 1× per 7 hari; uang dicadangkan saat diajukan. Finance menyetujui → transfer manual → orang **lain** mengonfirmasi dengan referensi bank; tolak mengembalikan saldo |
| Settlement & rekonsiliasi | Finance mencatat settlement (bruto, biaya gateway, neto ke bank). `php artisan payments:reconcile` mencocokkan pembayaran, refund, withdrawal dengan ledger, cek neraca saldo, saldo negatif, dan pembayaran macet |
| Admin (Filament) | Pembayaran (lihat, refund manual, rilis pendapatan yang ditahan), Pengembalian dana (selesaikan transfer manual), Pencairan (setujui/konfirmasi/tolak; nomor rekening lengkap hanya di halaman detail dan membukanya diaudit), Aturan komisi (four-eyes), Settlement, Ledger (baca saja). Hanya `finance_admin`; admin umum, CS, dan super admin tidak bisa melihat data keuangan (super admin hanya menyetujui komisi) |
| Audit | Setiap perubahan status pembayaran/order/refund/withdrawal dicatat di riwayat status + audit hash chain (tanpa nomor rekening) |
| Booking | Pembatalan oleh profesional (`POST /pro/appointments/{id}/cancel`, alasan wajib); event `AppointmentCancelled`/`AppointmentCompleted` untuk modul Payment |

## Bug yang ditemukan saat pengujian (sudah diperbaiki)
- Klien HTTP Xendit mengulang request yang ditolak 4xx (mis. refund yang tidak didukung) → sekarang hanya mengulang saat koneksi gagal.
- `migrate:fresh` di PostgreSQL gagal kedua kalinya karena fungsi trigger ledger sudah ada → `CREATE OR REPLACE FUNCTION`.

## Belum / di luar Phase 6 ini
| Item | Alasan / rencana |
|---|---|
| **Uji sandbox Xendit + rekonsiliasi 0 selisih (exit gate)** | Butuh akun & kunci sandbox dari pemilik bisnis. Yang wajib diverifikasi pertama: unit `amount` (kode mengasumsikan rupiah utuh), bentuk body webhook, refund per metode pembayaran |
| Rekonsiliasi terhadap laporan settlement gateway | Format laporan belum diketahui; saat ini rekonsiliasi internal (operasional vs ledger) dan settlement dicatat manual |
| Payout otomatis | Kode bank Indonesia di Xendit Payouts belum terdokumentasi publik; pencairan manual oleh finance |
| Biaya withdrawal ke-2 dalam 7 hari | Belum diputuskan (D-17) → ditolak, bukan dikenakan biaya |
| Pajak (PPN/PPh) | D-06 belum diputuskan; tidak ada baris pajak di ledger (akun 2300 disiapkan) |
| Biaya layanan klien | Kolom ada, selalu 0; refund menolak order dengan biaya klien sampai aturannya diputuskan |
| Layar Flutter Phase 6 | Checkout (buka halaman pembayaran), status, pendapatan & withdrawal profesional. Belum dibuat |
| `booking:confirm-for-testing` | Masih ada untuk dev/staging; dihapus setelah sandbox teruji |

## Asumsi yang perlu dikonfirmasi (🔶)
| Setting | Nilai sementara |
|---|---|
| `refund.full_refund_hours` | 24 |
| `refund.late_cancel_percent` | 50 |
| `settlement.dispute_window_days` | 3 |
| `withdrawals.min_minor` (ID) | 10000000 (Rp100.000) |
| `withdrawals.free_per_days` (ID) | 7 |
| `withdrawals.cooling_off_hours` (ID) | 24 |
| Komisi default ID | 1000 bps (10 %), seeder `DefaultCommissionSeeder` |
| Masa berlaku sesi pembayaran | 15 menit (`PAYMENT_SESSION_MINUTES`) |
