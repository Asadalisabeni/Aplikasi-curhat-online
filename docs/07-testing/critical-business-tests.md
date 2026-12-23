# Critical Business Tests

Sumber: master prompt pemilik produk (✅ DISEPAKATI). Aturan: aplikasi **tidak boleh** dinyatakan siap produksi sebelum ke-16 pengujian ini hijau ([roadmap](../06-delivery/roadmap.md)).

Status per 22 Des 2026. "Hijau" berarti test otomatis lulus **di SQLite dan PostgreSQL 17 lokal**; belum ada run CI (repo belum di-push).

| # | Pengujian | Fase | Status | Test otomatis |
|---|---|---|---|---|
| 1 | User dapat mendaftar dan login | 3 | ✅ hijau | `tests/Feature/Identity/RegistrationTest.php`, `AuthenticationTest.php` |
| 2 | Profesional dapat melakukan pendaftaran | 4 | ✅ hijau | `tests/Feature/Marketplace/ProfessionalOnboardingTest.php`, `VerificationTest.php` |
| 3 | Profesional tidak dapat menerima booking sebelum terverifikasi | 4 | ✅ hijau | `BookingTest.php` (*does not accept bookings for unverified, closed or suspended professionals*), `ProfessionalOnboardingTest.php` (*cannot open bookings before being verified*), `DiscoveryTest.php` |
| 4 | User dapat mencari profesional | 4 | ✅ hijau | `DiscoveryTest.php`; Flutter: `apps/client/test/booking_flow_test.dart` |
| 5 | User dapat melakukan booking | 4/6 | ✅ hijau | `BookingTest.php`; konfirmasi otomatis setelah pembayaran: `tests/Feature/Payment/PaymentFlowTest.php` |
| 6 | Sistem mencegah jadwal ganda | 4 | ✅ hijau | `BookingTest.php`, termasuk insert mentah yang ditolak exclusion constraint PostgreSQL (`23P01`) |
| 7 | User dapat melakukan pembayaran | 6 | 🟡 backend hijau dengan gateway *fake* | `Payment/PaymentFlowTest.php` (checkout → bayar → janji `confirmed`, idempoten, kedaluwarsa melepas slot, pembayaran telat/ganda di-refund), `XenditGatewayTest.php` (bentuk request Xendit via `Http::fake`, token webhook, status diambil ulang dari API, dedup). **Belum:** uji di sandbox Xendit, unit nominal (rupiah utuh vs minor) belum dikonfirmasi, layar Flutter |
| 8 | Komisi 10:90 dihitung benar | 6 | ✅ hijau | `Payment/CommissionTest.php`: contoh dokumen, uji properti 5.000 nominal acak (selalu pas dengan bruto), snapshot di order tidak berubah saat aturan berubah, aturan kategori, *fail closed* tanpa aturan, four-eyes |
| 9 | Pencatatan pendapatan profesional benar | 6 | ✅ hijau | `Payment/EarningsAndWithdrawalTest.php` (pending → available setelah 3 hari, ditahan bila sesi diakhiri karena keselamatan), `RefundPolicyTest.php` (bagian profesional setelah refund 100 %/50 %), `LedgerTest.php` (double-entry, idempoten, append-only; trigger PostgreSQL) |
| 10 | User dapat mengikuti konsultasi | 5 | 🟡 backend hijau | `tests/Feature/Consultation/ConsultationTest.php` (chat end-to-end, token video/suara, jendela waktu, akhir sesi, webhook). **Belum:** layar Flutter, uji dengan server LiveKit sungguhan (PoC D-09), konfirmasi via pembayaran (Phase 6) |
| 11 | User dapat memberi review setelah konsultasi | 7 | ✅ backend hijau | `tests/Feature/Phase7/ReviewTest.php`: hanya janji selesai, oleh kliennya, maks. 14 hari, sekali; tampil anonim; rating di profil; laporan profesional & moderasi. **Belum:** layar Flutter |
| 12 | Profesional dapat mengajukan withdrawal | 6 | ✅ hijau | `EarningsAndWithdrawalTest.php`: rekening wajib + masa tunggu 24 jam, minimum Rp100.000, maks. saldo tersedia, 1× per 7 hari |
| 13 | Finance admin dapat memproses pencairan | 6 | 🟡 hijau untuk alur **manual** | `EarningsAndWithdrawalTest.php`, `Admin/FinanceAdminTest.php`: setujui → transfer manual → konfirmasi oleh orang lain (four-eyes), tolak mengembalikan saldo. Payout otomatis lewat API belum dibangun (DL-005) |
| 14 | Seluruh transaksi memiliki audit trail | 3–6 | ✅ hijau | Audit hash chain + audit tiap aksi; Phase 6: riwayat status pembayaran/refund/withdrawal, jurnal ledger tak dapat diubah, `payments:reconcile` 0 selisih (`EarningsAndWithdrawalTest.php`) |
| 15 | Pengguna tidak dapat mengakses data klinis tanpa hak | 5/7 | ✅ hijau (lapisan aplikasi) | `ClinicalAccessTest.php` (catatan/ringkasan ditolak untuk klien, profesional lain, dan 7 role staf), `ConsultationTest.php` (sesi & pesan tersembunyi dari non-peserta), `SafetyAdminTest.php`. Skema DB terpisah + role DB = hardening Phase 9 Phase 7: akses staf hanya lewat break-glass (persetujuan orang kedua, 60 menit, diaudit) — `Phase7/BreakGlassTest.php`; tidak ada resource admin untuk data klinis — `Phase7/PermissionMatrixTest.php` |
| 16 | Fitur perlindungan pengguna sesuai prosedur yang disahkan | 5 | 🔴 **tidak dapat dinyatakan lulus** | Mekanismenya teruji (`SafetyTest.php`, `SafetyAdminTest.php`), tetapi **prosedur krisis belum disahkan Clinical Lead** (D-08); flag `safety.procedures_approved` mati |

## Cara menjalankan

```powershell
cd backend
./vendor/bin/pest                                   # SQLite in-memory
```
PostgreSQL (wajib untuk #6 tingkat database): lihat [environment-setup.md](../environment-setup.md#postgresql-lokal-tanpa-docker).
