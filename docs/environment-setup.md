# Environment Setup

## Prasyarat
| Tool | Versi | Catatan |
|---|---|---|
| PHP | 8.3+ (produksi 8.4) | Ekstensi: `pdo_pgsql`, `pdo_sqlite`, `intl`, `zip`, `bcmath` |
| Composer | 2.x | |
| PostgreSQL | 17 | Wajib untuk fitur khusus PostgreSQL (trigger audit, exclusion constraint booking). Docker atau biner lokal (lihat di bawah) |
| Terraform | ≥ 1.10 (diuji 1.17.3) | Untuk `infra/terraform/` |
| Docker | terbaru | Untuk `infra/docker-compose.yml` |
| Flutter | stable (diuji 3.50.4 / Dart 3.14.4) | Untuk `mobile/`. Build Android butuh JDK 21 + Android SDK (diuji: platform 36, build-tools 37.0.0, dipasang via `android sdk install` dari cmdline-tools 24.0); build iOS butuh macOS + Xcode |

## Backend — cara cepat tanpa Docker (SQLite)
```powershell
cd backend
composer install
copy .env.example .env
php artisan key:generate
```
Lalu di `.env` set `DB_CONNECTION=sqlite` (hapus baris `DB_HOST`…`DB_PASSWORD`), kemudian:
```powershell
php artisan migrate:fresh --seed
php artisan serve
```

## Backend — dengan Docker (PostgreSQL, Redis, Mailpit, MinIO)
```powershell
copy backend\.env.example backend\.env
docker compose -f infra/docker-compose.yml up -d
docker compose -f infra/docker-compose.yml exec app php artisan key:generate
docker compose -f infra/docker-compose.yml exec app php artisan migrate:fresh --seed
```
- API: http://localhost:8000/api/v1 · Admin: http://localhost:8000/admin · Email lokal: http://localhost:8025 · Dok API (lokal saja): http://localhost:8000/docs/api

## PostgreSQL lokal tanpa Docker

Untuk mesin tanpa Docker/virtualisasi. Biner resmi EDB (zip, tanpa hak admin), contoh di `C:\Users\<anda>\dev\pgsql`:
```powershell
initdb -D $HOME\dev\pgdata -U postgres -W --auth=scram-sha-256 -E UTF8 --locale=C
pg_ctl -D $HOME\dev\pgdata -l $HOME\dev\pgdata\server.log start
```
Server **tidak** berjalan otomatis setelah restart; jalankan lagi `pg_ctl … start`. Buat role `platform` dan database `platform` serta `platform_test`, lalu isi `DB_*` di `backend/.env` (di-ignore git).

Menjalankan test di PostgreSQL (PowerShell):
```powershell
$env:DB_CONNECTION="pgsql"; $env:DB_DATABASE="platform_test"; $env:DB_USERNAME="platform"; $env:DB_PASSWORD="<password lokal>"
vendor/bin/pest
```
Koneksi `pgsql` selalu memakai zona waktu sesi UTC (`config/database.php`); jangan dihapus — tanpa itu server non-UTC menyimpan jadwal bergeser.

## Flutter di Windows: batas panjang path

`flutter test` gagal mengompilasi shader (`ink_sparkle.frag`) bila path proyek terlalu panjang (batas 260 karakter Windows). Letakkan repo di path pendek (mis. `C:\src\platform`) atau aktifkan *Long Paths* Windows (butuh admin).
```powershell
cd mobile
flutter pub get
dart format --output=none --set-exit-if-changed .
flutter analyze
cd packages/design_system; flutter test; cd ../api_client; flutter test
```

## Membuat akun staf pertama (lokal)
```powershell
php artisan tinker
```
```php
$u = App\Modules\Identity\Models\User::factory()->create(['email' => 'admin@local.test']);
$u->assignRole('super_admin');
```
Password factory: `correct-horse-battery` (hanya lokal). Saat login pertama di `/admin`, panel mewajibkan pemasangan aplikasi authenticator (TOTP).

## Pemeriksaan kualitas
```powershell
cd backend
vendor/bin/pest
vendor/bin/phpstan analyse
vendor/bin/pint --test
php artisan scramble:export --path=../docs/api/openapi.json
```

## Aturan environment
- Seeder kebijakan **DRAF** menolak berjalan di produksi; seeder referensi (negara, role) aman di semua environment.
- Tidak ada secret di repo. `.env.example` hanya placeholder.
- OTP SMS hanya ditulis ke log lokal; produksi membutuhkan adapter penyedia SMS/WhatsApp (belum diputuskan).

## Konsultasi lokal (Phase 5)

- **Chat realtime:** isi `REVERB_APP_ID/KEY/SECRET` di `backend/.env` (nilai acak lokal), set `BROADCAST_CONNECTION=reverb`, lalu jalankan `php artisan reverb:start`. Tanpa itu chat tetap bekerja lewat REST (`GET .../messages?after_id=`), hanya tidak realtime.
- **Suara/video:** isi `LIVEKIT_URL`, `LIVEKIT_API_KEY`, `LIVEKIT_API_SECRET` dari server LiveKit dev Anda. Kosong = suara/video membalas 503 `rtc-unavailable`.
- **Mengonfirmasi janji tanpa pembayaran** (hanya local/testing/staging, ditolak di production):

```powershell
php artisan booking:confirm-for-testing <appointment-id>
```

## Pembayaran lokal (Phase 6)

- Default `PAYMENT_GATEWAY=fake`: tidak ada uang sungguhan dan tidak ada panggilan keluar. Gateway *fake* **ditolak di production** (aplikasi gagal start).
- Alur uji: tahan slot → `POST /api/v1/appointments/{id}/checkout` (header `Idempotency-Key`) → simulasikan klien membayar:

```powershell
php artisan payments:simulate <appointment-id>
```

  Tambah `--expire` untuk mensimulasikan pembayaran kedaluwarsa. Hanya local/testing/staging.
- Refund dijalankan oleh outbox (`php artisan outbox:relay`, juga tiap menit lewat scheduler).
- Scheduler (`php artisan schedule:work`) juga menjalankan: sinkron pembayaran yang tertinggal webhook (5 menit), rilis pendapatan setelah masa sengketa (per jam), `payments:reconcile` (harian, keluar non-zero bila ada selisih).
- **Xendit sandbox (belum pernah dijalankan):** isi `PAYMENT_GATEWAY=xendit`, `XENDIT_SECRET_KEY` (kunci *development*), `XENDIT_WEBHOOK_TOKEN` (token verifikasi callback di dashboard), lalu daftarkan URL webhook `https://<host>/api/v1/payments/xendit/webhook` untuk event `payment_session.*` dan `refund.*`. Yang wajib dicek pertama: apakah `amount` dalam rupiah utuh (asumsi kode) atau unit minor.

## Notifikasi & tugas terjadwal (Phase 8)
- Notifikasi dikirim lewat outbox. Lokal, jalankan `php artisan outbox:relay` (atau `php artisan schedule:work`, yang juga menjalankan pengingat sesi tiap menit, anonimisasi akun tiap jam, dan pembersihan file ekspor data harian).
- Email memakai mailer yang dikonfigurasi (`MAIL_MAILER=log` atau Mailpit). Push memakai `PUSH_DRIVER=log` (hanya dicatat di log) sampai kredensial Firebase ada.
- Untuk FCM: buat service account di Firebase, simpan file JSON-nya **di luar repo**, isi `PUSH_DRIVER=fcm` dan `FIREBASE_CREDENTIALS=<path file>` di `backend/.env`. Adapter FCM belum pernah diuji ke Firebase.
- Ekspor data pengguna disimpan terenkripsi di disk `local` (`storage/app/private/data-exports`) selama 7 hari.
