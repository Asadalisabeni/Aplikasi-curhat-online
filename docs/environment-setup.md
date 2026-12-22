# Environment Setup

## Prasyarat
| Tool | Versi | Catatan |
|---|---|---|
| PHP | 8.3+ (produksi 8.4) | Ekstensi: `pdo_pgsql`, `pdo_sqlite`, `intl`, `zip`, `bcmath` |
| Composer | 2.x | |
| PostgreSQL | 17 (via Docker) | Wajib untuk fitur khusus PostgreSQL (trigger audit, nanti exclusion constraint booking) |
| Docker | terbaru | Untuk `infra/docker-compose.yml` |
| Flutter | stable (3.50 saat ditulis) | Untuk `mobile/` |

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
