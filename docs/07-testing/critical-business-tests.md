# Critical Business Tests

Sumber: master prompt pemilik produk (✅ DISEPAKATI). Aturan: aplikasi **tidak boleh** dinyatakan siap produksi sebelum ke-16 pengujian ini hijau ([roadmap](../06-delivery/roadmap.md)).

Status per 22 Des 2026. "Hijau" berarti test otomatis lulus **di SQLite dan PostgreSQL 17 lokal**; belum ada run CI (repo belum di-push).

| # | Pengujian | Fase | Status | Test otomatis |
|---|---|---|---|---|
| 1 | User dapat mendaftar dan login | 3 | ✅ hijau | `tests/Feature/Identity/RegistrationTest.php`, `AuthenticationTest.php` |
| 2 | Profesional dapat melakukan pendaftaran | 4 | ✅ hijau | `tests/Feature/Marketplace/ProfessionalOnboardingTest.php`, `VerificationTest.php` |
| 3 | Profesional tidak dapat menerima booking sebelum terverifikasi | 4 | ✅ hijau | `BookingTest.php` (*does not accept bookings for unverified, closed or suspended professionals*), `ProfessionalOnboardingTest.php` (*cannot open bookings before being verified*), `DiscoveryTest.php` |
| 4 | User dapat mencari profesional | 4 | ✅ hijau | `DiscoveryTest.php`; Flutter: `apps/client/test/booking_flow_test.dart` |
| 5 | User dapat melakukan booking | 4 | ✅ hijau (sampai status *held*) | `BookingTest.php`. Konfirmasi setelah pembayaran = Phase 6 |
| 6 | Sistem mencegah jadwal ganda | 4 | ✅ hijau | `BookingTest.php`, termasuk insert mentah yang ditolak exclusion constraint PostgreSQL (`23P01`) |
| 7 | User dapat melakukan pembayaran | 6 | ⏳ belum | — |
| 8 | Komisi 10:90 dihitung benar | 6 | ⏳ belum | — |
| 9 | Pencatatan pendapatan profesional benar | 6 | ⏳ belum | — |
| 10 | User dapat mengikuti konsultasi | 5 | 🟡 backend hijau | `tests/Feature/Consultation/ConsultationTest.php` (chat end-to-end, token video/suara, jendela waktu, akhir sesi, webhook). **Belum:** layar Flutter, uji dengan server LiveKit sungguhan (PoC D-09), konfirmasi via pembayaran (Phase 6) |
| 11 | User dapat memberi review setelah konsultasi | 5/7 | ⏳ belum | — |
| 12 | Profesional dapat mengajukan withdrawal | 6 | ⏳ belum | — |
| 13 | Finance admin dapat memproses pencairan | 6 | ⏳ belum | — |
| 14 | Seluruh transaksi memiliki audit trail | 3–6 | 🟡 sebagian | Audit hash chain + audit tiap aksi booking/verifikasi/sesi/catatan klinis (tanpa isi); transaksi pembayaran Phase 6 |
| 15 | Pengguna tidak dapat mengakses data klinis tanpa hak | 5 | ✅ hijau (lapisan aplikasi) | `ClinicalAccessTest.php` (catatan/ringkasan ditolak untuk klien, profesional lain, dan 7 role staf), `ConsultationTest.php` (sesi & pesan tersembunyi dari non-peserta), `SafetyAdminTest.php`. Skema DB terpisah + role DB = hardening Phase 9 |
| 16 | Fitur perlindungan pengguna sesuai prosedur yang disahkan | 5 | 🔴 **tidak dapat dinyatakan lulus** | Mekanismenya teruji (`SafetyTest.php`, `SafetyAdminTest.php`), tetapi **prosedur krisis belum disahkan Clinical Lead** (D-08); flag `safety.procedures_approved` mati |

## Cara menjalankan

```powershell
cd backend
./vendor/bin/pest                                   # SQLite in-memory
```
PostgreSQL (wajib untuk #6 tingkat database): lihat [environment-setup.md](../environment-setup.md#postgresql-lokal-tanpa-docker).
