# Phase 4 — Core Marketplace: Status

Tanggal: 22 Des 2026. **Backend dan layar Flutter Phase 4 selesai dan teruji lokal (test otomatis, belum dijalankan di perangkat/emulator).**

## Selesai & terverifikasi lokal
Diuji di **SQLite dan PostgreSQL 17.12** (PHP 8.3.30). Hasil terakhir: **136 test; PostgreSQL 135 lulus / 1 skip, SQLite 133 lulus / 3 skip** (skip = test khusus driver lain). PHPStan level 6: 0 error. Pint bersih. OpenAPI 32 path tanpa error.

| Area | Isi |
|---|---|
| Modul `Professional` | Pendaftaran (wajib telepon terverifikasi, kategori mengikuti feature flag → psikiater tertutup per DL-001), spesialisasi, bahasa, zona waktu; kredensial dengan **nomor terenkripsi** (key ring `identity_docs`) dan **dokumen dienkripsi aplikasi sebelum disimpan**; layanan (metode × durasi × harga, nonaktif bukan dihapus); pengajuan dengan daftar kekurangan; buka/tutup pemesanan hanya setelah terverifikasi |
| Verifikasi (Filament) | Antrean untuk `verification_officer` (`professionals.verify`); verifikasi wajib mencentang izin praktik yang masih berlaku; tolak dengan alasan yang dibaca pendaftar lalu bisa ajukan ulang; suspend menutup pemesanan seketika; **tidak bisa meninjau diri sendiri**; unduh dokumen diaudit; riwayat keputusan append-only |
| Modul `Scheduling` | Jam kerja mingguan di zona waktu profesional (grid 15 menit, tanpa tumpang tindih), periode blokir; slot dihitung dengan minimum notice, horizon, grid, blokir, dan waktu yang sudah dipesan |
| Modul `Booking` | Hold slot (`Idempotency-Key` wajib) dengan snapshot harga; batas 3 hold belum dibayar per klien; batal hold; hold kedaluwarsa otomatis (scheduler tiap menit) dan langsung dilepas saat ada pemesanan baru; riwayat status append-only; audit setiap perubahan |
| Pencegahan jadwal ganda | 3 lapis: validasi slot; cek overlap dalam transaksi + advisory lock per profesional/klien; **exclusion constraint PostgreSQL** untuk profesional **dan** klien (terbukti menolak insert mentah) |
| Discovery publik | Hanya profesional terverifikasi + menerima pemesanan + kategori & metode terbuka; pencarian nama/bio (case-insensitive), filter kategori/spesialisasi/metode/bahasa/harga (metode+harga harus cocok di layanan yang sama), sort harga/pengalaman; profil publik tanpa ID akun, email, atau kredensial |
| Kontrak antar-modul | `Identity\Contracts\UserDirectory`, `Professional\Contracts\ProfessionalDirectory`, `Scheduling\Contracts\{SlotFinder, BusyTimeProvider}`; batas modul ditegakkan test arsitektur untuk 8 modul |

## Layar Flutter (Phase 4)
Diuji dengan **33 test** Flutter (widget + API dengan backend palsu yang mengikuti bentuk respons backend asli), `flutter analyze` dan `dart format` bersih.

| Aplikasi | Layar |
|---|---|
| Klien | Cari profesional (teks, kategori, metode, urutan, muat lebih banyak), profil publik, pilih layanan, pilih jadwal 14 hari (waktu perangkat), masuk saat diperlukan, tahan slot dengan `Idempotency-Key` yang dipakai ulang saat retry, konflik slot → pesan + muat ulang jadwal, layar "slot ditahan", Janji saya (mendatang/selesai/dibatalkan, batalkan hold) |
| Profesional | Masuk, verifikasi telepon (SMS OTP), isi/ubah profil, unggah dokumen (foto/pindaian), layanan & tarif, jam kerja mingguan & cuti, kirim untuk verifikasi (daftar kekurangan dari server), status verifikasi + alasan penolakan, buka/tutup pemesanan setelah terverifikasi, jadwal mendatang |
| Bersama (`packages/app_core`) | Sesi, token di Keychain/Keystore (`flutter_secure_storage`), layar Masuk, format Rupiah & tanggal Indonesia, pemetaan error ke status layar (offline/gagal) tanpa membocorkan detail teknis |

Backend ikut ditambah `professional_name` pada respons janji klien (lewat kontrak `ProfessionalDirectory::publicNames`, tanpa N+1).

## Bug yang ditemukan oleh PostgreSQL lokal (sudah diperbaiki)
Server PostgreSQL dengan zona waktu default selain UTC menyimpan semua `timestamptz` bergeser (Laravel mengirim timestamp tanpa offset). Akibatnya **tabrakan jadwal tidak terdeteksi**. Di CI dan RDS (default UTC) bug ini tersembunyi. Perbaikan: koneksi `pgsql` selalu `timezone = UTC` + test regresi `tests/Unit/Shared/DatabaseTimezoneTest.php`.

## Belum / di luar Phase 4 ini
| Item | Alasan / rencana |
|---|---|
| Uji di perangkat/emulator dan build APK | Folder `android/`/`ios/` belum dibuat (menunggu bundle ID, D-15). Emulator tidak bisa jalan di mesin dev saat ini (virtualisasi mati) |
| Unggah PDF kredensial dari aplikasi | Saat ini foto/pindaian JPG/PNG via `image_picker` (flutter.dev). `file_picker` belum dipakai: publisher pub.dev berganti, perlu ditinjau dulu |
| Pendaftaran akun klien, lupa kata sandi di aplikasi | Endpoint ada sejak Phase 3; layar Flutter belum (saat ini hanya Masuk) |
| Teks UI multi-bahasa (gen-l10n) | Teks masih Bahasa Indonesia langsung di kode; dipindah ke ARB sebelum ekspansi negara |
| Isi layar bantuan darurat | Tombol "Bantuan" belum membuka konten: nomor dan prosedur krisis harus disahkan Clinical Lead (critical test #16) |
| Instant booking | Ditunda per DL-001 (flag `consultation.instant` mati) |
| Konfirmasi booking setelah bayar, pembatalan sesi berbayar & refund | Phase 6 |
| Terima/tolak manual oleh profesional (D-20) | Saat ini auto-accept untuk slot yang dibuka (sesuai rekomendasi D-20); opsi manual menunggu keputusan |
| Filter "tersedia pada tanggal" di discovery, rating | Butuh indeks slot / modul Review |
| Penanganan janji temu yang sudah ada saat profesional disuspend | Phase 5/6 (butuh refund & notifikasi) |
| Notifikasi ke verification officer saat ada pengajuan baru | Modul Notification |
| Uji beban/konkurensi nyata (banyak request paralel ke slot sama) | Phase 9; jaminan saat ini = exclusion constraint + test insert mentah |

## Penyimpangan dari dokumen arsitektur (sementara)
- Yurisdiksi disederhanakan menjadi `professional_profiles.country_code` (MVP hanya `ID`); tabel `jurisdictions` dibuat saat ekspansi negara.
- Slot disimpan sebagai `starts_at`/`ends_at` (`timestamptz`), bukan kolom `tstzrange`; constraint memakai `tstzrange(starts_at, ends_at, '[)')`.

## Asumsi yang perlu dikonfirmasi (🔶, dapat diubah admin di `system_settings` tanpa deploy)
| Setting | Nilai sementara |
|---|---|
| `booking.min_notice_minutes` | 120 |
| `booking.max_advance_days` | 60 |
| `booking.slot_step_minutes` | 30 |
| `booking.allowed_durations` | 30, 45, 60, 90 menit |
| `booking.hold_minutes` | 10 |
| `pricing.min_price_minor` / `max` (ID) | Rp50.000 / Rp5.000.000 |
| Maks. hold belum dibayar per klien | 3 (konstanta kode) |
| Daftar spesialisasi | 12 usulan, perlu ditinjau Clinical Lead |

Uang disimpan sebagai integer **minor unit ISO 4217** (IDR berdesimal 2: Rp150.000 = `15000000`).
