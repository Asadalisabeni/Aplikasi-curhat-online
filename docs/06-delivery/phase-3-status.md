# Phase 3 — Foundation: Status

Tanggal: 22 Des 2026. Fase **belum selesai**; increment kedua (backend & admin fondasi lengkap, verifikasi CI/PostgreSQL/Flutter belum).

## Selesai & terverifikasi lokal (PHP 8.3.30, SQLite)
| Area | Isi | Bukti |
|---|---|---|
| Monorepo | `backend/`, `mobile/`, `infra/`, `docs/`, konvensi (`.editorconfig`, `.gitattributes`, PR template, CODEOWNERS) | — |
| Backend | Laravel 13.48, Filament 5.12, Sanctum 4.5, spatie/laravel-permission 8.6, Pest 4.7, Larastan 3.16, Scramble 0.13 | `composer.lock` |
| Kerangka modul | `app/Modules/{Identity,Region,Consent,Audit,Settings}` + `ModuleServiceProvider` (migrasi & route `/api/v1` per modul) | test arsitektur |
| Error API | RFC 9457 problem+json, `X-Request-Id`, pesan id/en via `Accept-Language` | test |
| Identity | Registrasi (tanpa membocorkan keberadaan email), verifikasi email OTP, login, refresh token berotasi + deteksi reuse, logout, lupa/reset password, verifikasi telepon, daftar & cabut perangkat, rate limit, blokir akun nonaktif | 42 test |
| Aturan MVP (DL-001) | Hanya negara aktif (`ID`), usia minimum 18 dari konfigurasi negara | test |
| Consent | Dokumen kebijakan berversi, persetujuan data kesehatan terpisah & wajib, riwayat append-only | test |
| RBAC | 10 role (9 + Clinical Safety Officer), katalog permission, least privilege | test |
| Admin | Panel Filament `/admin`, hanya staf aktif, **MFA TOTP wajib** + recovery codes | test |
| Audit | Audit log append-only dengan hash chain (deteksi manipulasi); trigger PostgreSQL menolak UPDATE/DELETE/TRUNCATE | test (trigger: CI pgsql) |
| Data sensitif | Tujuan OTP & token disimpan sebagai hash | test |
| Enkripsi field | Key ring per kelas data (personal, clinical, messages, identity_docs, finance), XChaCha20-Poly1305, kelas data terikat sebagai associated data, rotasi kunci (`fe1:<keyId>:…`), tolak jalan di production tanpa kunci; tanggal lahir memakai kelas `personal` | test |
| Idempotency | Middleware `idempotent`: header `Idempotency-Key` wajib, replay respons tersimpan (terenkripsi), 422 jika body berbeda, 409 jika masih diproses, 5xx tidak disimpan, scope per user, kedaluwarsa 24 jam | test |
| Outbox | Event ditulis dalam transaksi yang sama, relay `outbox:relay` tiap menit (`SKIP LOCKED` di PostgreSQL), backoff eksponensial, gagal permanen setelah 10 percobaan | test |
| Logging | Redaksi PII otomatis di semua channel (kunci sensitif, email, telepon, Bearer token), channel `json` ke stderr untuk container | test end-to-end ke file |
| Feature flags & settings | Flag global + override per negara (default mati bila tidak dikenal), `system_settings` berversi cache, setiap perubahan diaudit; default sesuai DL-001/DL-002 (psikiater, minor, wallet mati; dispute 3 hari; fee bearer QRIS/VA platform, kartu klien, e-wallet `null` menunggu D-21) | test |
| Bootstrap app | `GET /api/v1/config/bootstrap`: negara aktif, fitur, `min_supported_version`, locale | test |
| Admin: pengguna | Daftar & detail (tanpa tanggal lahir/data klinis), suspend dengan alasan ≥10 karakter → semua sesi dicabut + audit; aktifkan kembali; tidak ada create/edit/delete; super admin hanya bisa disuspend super admin; tidak bisa suspend diri sendiri | test Livewire |
| Admin: audit log | Read-only, hanya permission `audit.view` | test Livewire |
| Dok API | OpenAPI 3.1 dari kode → [docs/api/openapi.json](../api/openapi.json) | ekspor tanpa error |

Hasil terakhir: **Pest 83 lulus, 1 di-skip** (khusus PostgreSQL), 283 assertion, **PHPStan level 6: 0 error**, **Pint: bersih**, ekspor OpenAPI 14 path tanpa error.

## Pembaruan 22 Des 2026 (setelah tool terpasang)
- Test di **PostgreSQL 17.12 lokal**: semua lulus, termasuk trigger audit; menemukan dan memperbaiki bug zona waktu sesi (lihat [phase-4-status](phase-4-status.md)).
- **Flutter 3.50.4**: `analyze`, `dart format`, dan 7 test lulus (setelah migrasi `package:flutter/material.dart` → `package:material_ui`, dan dari path pendek).
- **Terraform 1.17.3**: `fmt -check` dan `validate` lulus untuk `bootstrap` dan `envs/staging` (provider AWS 6.75.0); lock file multi-platform di-commit. Belum ada `plan`/`apply`.
- Docker & CI masih belum diverifikasi.

## Ditulis tetapi BELUM diverifikasi (status awal)
| Item | Alasan | Diverifikasi oleh |
|---|---|---|
| Flutter workspace (design system, api_client + test refresh token, dua app) | Flutter SDK tidak terpasang di mesin pengembangan | `mobile-ci.yml` |
| Test di PostgreSQL (termasuk trigger audit) | PostgreSQL & Docker tidak terpasang | matrix `pgsql` di `backend-ci.yml` |
| Dockerfile & docker-compose | Docker tidak terpasang | menjalankan compose |
| Workflow CI | Repo belum di-push ke GitHub | run pertama |
| Terraform AWS staging (`infra/terraform/`) dan image `web` (nginx) | Terraform, AWS CLI, Docker tidak terpasang; belum ada akun AWS | `infra-ci.yml` (fmt, validate, Checkov) lalu `terraform plan` di akun staging |
| Unique index NULLS NOT DISTINCT untuk settings & \`SKIP LOCKED\` outbox | Jalur khusus PostgreSQL | matrix \`pgsql\` |
| Guard \`Outbox::record()\` di luar transaksi | Test memakai RefreshDatabase yang selalu membungkus transaksi | test integrasi tanpa RefreshDatabase (belum ada) |

## Penyimpangan dari dokumen arsitektur (disengaja, sementara)
- `user_profiles` sementara milik modul Identity; pindah ke modul Profile saat dibangun.
- Audit log masih di skema `public`; pemisahan skema PostgreSQL + role DB (`audit`, `clinical`, `finance`) dilakukan bersama modul Clinical/Finance agar bisa diuji di PostgreSQL.
- Panel finance & clinical terpisah belum dibuat (belum ada fiturnya).

- Enkripsi field memakai kunci dari environment (diisi dari secret manager), **belum envelope encryption via KMS**. Formatnya sudah menyimpan `keyId` sehingga migrasi ke data key yang dibungkus KMS tidak mengubah ciphertext lama.

## Sisa pekerjaan Phase 3
1. Push ke GitHub → verifikasi CI (Flutter, PostgreSQL) dan perbaiki temuan.
2. Flutter: alur auth, `go_router` dengan guard, penyimpanan token aman, generate l10n, folder platform (butuh bundle ID → keputusan brand D-15). Sengaja ditunda sampai skeleton lolos CI.
3. Infra: Terraform staging AWS `ap-southeast-3` sudah ditulis ([DL-003](../00-decisions/decision-log.md#dl-003), [README](../../infra/terraform/README.md)). Sisa: `plan`/`apply` pertama di akun AWS, pipeline deploy via OIDC, dan menutup celah yang tercantum di README tersebut.
