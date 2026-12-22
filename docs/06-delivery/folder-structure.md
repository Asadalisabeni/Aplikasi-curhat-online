# Project Folder Structure

Monorepo 💡 (satu repositori, CI per path). Alternatif: repo terpisah per aplikasi — dipilih bila tim dipisah per platform.

```
/
├── backend/                         # Laravel 13 modular monolith
│   ├── app/
│   │   ├── Modules/
│   │   │   ├── Identity/
│   │   │   │   ├── Contracts/       # API publik modul (interface, DTO)
│   │   │   │   ├── Domain/          # entity, value object, enum, state machine
│   │   │   │   ├── Application/     # action / service use case
│   │   │   │   ├── Infrastructure/  # Eloquent model, repository, adapter eksternal
│   │   │   │   ├── Http/            # controller, FormRequest, API Resource, routes.php
│   │   │   │   ├── Policies/
│   │   │   │   ├── Events/ Listeners/ Jobs/
│   │   │   │   ├── Filament/        # resource admin milik modul
│   │   │   │   ├── Database/        # migrations/, factories/, seeders/
│   │   │   │   └── Tests/           # Unit/, Feature/
│   │   │   ├── Profile/  Consent/  Region/  Professional/  Scheduling/
│   │   │   ├── Booking/  Consultation/  Clinical/  Payment/  Ledger/
│   │   │   ├── Payout/  Safety/  Content/  Community/  Moderation/
│   │   │   ├── Review/  Notification/  Subscription/  Audit/
│   │   ├── Shared/                  # Money, Idempotency, Outbox, Encryption, Problem+JSON
│   │   └── Providers/
│   ├── config/  routes/  bootstrap/  public/
│   ├── database/                    # migrasi lintas modul (extensions, schemas, roles)
│   ├── tests/Architecture/          # Pest arch() — aturan batas modul
│   ├── docker/                      # Dockerfile, php.ini, supervisord
│   ├── phpstan.neon  pint.json  composer.json
│   └── .env.example                 # hanya placeholder, tanpa secret
│
├── mobile/                          # Flutter workspace
│   ├── apps/
│   │   ├── client/                  # flavor klien (lib/main.dart, android/, ios/)
│   │   └── professional/            # flavor profesional
│   ├── packages/
│   │   ├── core/                    # config, env, error, result, logger, router guards
│   │   ├── design_system/           # token, theme, komponen reusable
│   │   ├── api_client/              # Dio, interceptor, DTO hasil generate OpenAPI
│   │   ├── auth/                    # login, OTP, token storage
│   │   ├── consultation/            # chat, RTC wrapper, room UI (dipakai kedua app)
│   │   ├── l10n/                    # ARB id/en
│   │   └── features_*/              # discovery, booking, payment, earnings, ... (per fitur)
│   │       └── lib/src/{data,domain,application,presentation}/
│   ├── integration_test/
│   ├── analysis_options.yaml
│   └── pubspec.yaml                 # workspace root
│
├── infra/
│   ├── terraform/                   # modules/, envs/{staging,production}/
│   ├── docker-compose.yml           # dev lokal: app, pgsql, redis, reverb, mailpit, minio
│   └── runbooks/                    # backup-restore, incident, breach, payout-failure
│
├── docs/                            # dokumen ini (lihat README)
│   ├── 00-decisions/  01-product/  02-architecture/  03-security/
│   ├── 04-payments/  05-design/  06-delivery/  research/
│   └── (nanti) api/  database/  deployment/  testing/  manuals/
│
├── .github/
│   ├── workflows/                   # backend-ci.yml, mobile-ci.yml, deploy-*.yml, security-scan.yml
│   ├── CODEOWNERS                   # mis. Modules/Ledger & Payment wajib review finance-eng
│   └── pull_request_template.md     # checklist DoD (master prompt §17)
├── .editorconfig  .gitignore  .gitleaks.toml
└── README.md
```

## Konvensi
- Branch: trunk-based, PR kecil, minimal 1 reviewer; modul `Ledger`, `Payment`, `Payout`, `Clinical`, `Identity` wajib 2 reviewer (CODEOWNERS).
- Commit: Conventional Commits.
- PHP: PSR-12 via Pint, Larastan level max untuk modul baru.
- Dart: `flutter_lints`/`very_good_analysis`, format otomatis.
- ADR baru di `docs/00-decisions/adr/NNNN-judul.md` untuk setiap keputusan arsitektur.
