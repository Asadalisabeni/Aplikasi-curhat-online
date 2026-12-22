# Phase 3 — Foundation: Status

Tanggal: 22 Des 2026. Fase **belum selesai**; ini increment pertama.

## Selesai & terverifikasi lokal (PHP 8.3.30, SQLite)
| Area | Isi | Bukti |
|---|---|---|
| Monorepo | `backend/`, `mobile/`, `infra/`, `docs/`, konvensi (`.editorconfig`, `.gitattributes`, PR template, CODEOWNERS) | — |
| Backend | Laravel 13.48, Filament 5.12, Sanctum 4.5, spatie/laravel-permission 8.6, Pest 4.7, Larastan 3.16, Scramble 0.13 | `composer.lock` |
| Kerangka modul | `app/Modules/{Identity,Region,Consent,Audit}` + `ModuleServiceProvider` (migrasi & route `/api/v1` per modul) | test arsitektur |
| Error API | RFC 9457 problem+json, `X-Request-Id`, pesan id/en via `Accept-Language` | test |
| Identity | Registrasi (tanpa membocorkan keberadaan email), verifikasi email OTP, login, refresh token berotasi + deteksi reuse, logout, lupa/reset password, verifikasi telepon, daftar & cabut perangkat, rate limit, blokir akun nonaktif | 42 test |
| Aturan MVP (DL-001) | Hanya negara aktif (`ID`), usia minimum 18 dari konfigurasi negara | test |
| Consent | Dokumen kebijakan berversi, persetujuan data kesehatan terpisah & wajib, riwayat append-only | test |
| RBAC | 10 role (9 + Clinical Safety Officer), katalog permission, least privilege | test |
| Admin | Panel Filament `/admin`, hanya staf aktif, **MFA TOTP wajib** + recovery codes | test |
| Audit | Audit log append-only dengan hash chain (deteksi manipulasi); trigger PostgreSQL menolak UPDATE/DELETE/TRUNCATE | test (trigger: CI pgsql) |
| Data sensitif | Tanggal lahir terenkripsi; tujuan OTP & token disimpan sebagai hash | test |
| Dok API | OpenAPI 3.1 dari kode → [docs/api/openapi.json](../api/openapi.json) | ekspor tanpa error |

Hasil terakhir: **Pest 41 lulus, 1 di-skip** (khusus PostgreSQL), **PHPStan level 6: 0 error**, **Pint: bersih**.

## Ditulis tetapi BELUM diverifikasi
| Item | Alasan | Diverifikasi oleh |
|---|---|---|
| Flutter workspace (design system, api_client + test refresh token, dua app) | Flutter SDK tidak terpasang di mesin pengembangan | `mobile-ci.yml` |
| Test di PostgreSQL (termasuk trigger audit) | PostgreSQL & Docker tidak terpasang | matrix `pgsql` di `backend-ci.yml` |
| Dockerfile & docker-compose | Docker tidak terpasang | menjalankan compose |
| Workflow CI | Repo belum di-push ke GitHub | run pertama |

## Penyimpangan dari dokumen arsitektur (disengaja, sementara)
- `user_profiles` sementara milik modul Identity; pindah ke modul Profile saat dibangun.
- Audit log masih di skema `public`; pemisahan skema PostgreSQL + role DB (`audit`, `clinical`, `finance`) dilakukan bersama modul Clinical/Finance agar bisa diuji di PostgreSQL.
- Panel finance & clinical terpisah belum dibuat (belum ada fiturnya).

## Sisa pekerjaan Phase 3
1. Verifikasi CI (Flutter, PostgreSQL) dan perbaiki temuan.
2. Flutter: alur auth, `go_router` dengan guard, penyimpanan token aman, generate l10n, folder platform (butuh bundle ID → keputusan brand D-15).
3. Backend: idempotency middleware, transactional outbox, logging terstruktur tanpa PII, enkripsi field via KMS (envelope), feature flags & `system_settings`.
4. Filament: viewer audit log (read-only, permission `audit.view`), manajemen user dasar.
5. Infra: Terraform untuk staging di region Jakarta (D-10), secret manager, observability.
