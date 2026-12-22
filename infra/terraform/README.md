# Infrastruktur AWS — Terraform

Keputusan: [DL-003](../../docs/00-decisions/decision-log.md#dl-003) — AWS, region Jakarta `ap-southeast-3`.

> **Status: ditulis, BELUM pernah di-`plan` atau di-`apply`.** Belum ada akun AWS yang terhubung, dan Terraform belum terpasang di mesin pengembangan. Validasi sintaks berjalan di CI (`infra-ci.yml`) setelah repo di-push. Perkiraan biaya ada di [cost-estimate.md](../../docs/06-delivery/cost-estimate.md); angka sebenarnya harus dicek di AWS Pricing Calculator.

## Struktur

| Folder | Isi |
|---|---|
| `bootstrap/` | Sekali per akun: bucket S3 state (versioning, KMS, TLS-only) |
| `modules/network` | VPC 3 tier × 3 AZ: public (ALB, NAT), private (ECS), isolated (RDS, cache; tanpa rute internet); S3 gateway endpoint; VPC flow logs (REJECT) |
| `modules/security` | KMS `infra` + satu KMS per kelas data; wadah secret `APP_KEY` dan `FIELD_KEYS_*` |
| `modules/data` | RDS PostgreSQL 17 (TLS wajib, password dikelola RDS, log tanpa nilai parameter), ElastiCache Valkey (TLS + auth token) |
| `modules/storage` | Bucket upload privat, SSE-KMS, versioning, TLS-only |
| `modules/app` | ECR, ECS Fargate (web = nginx + php-fpm, worker, scheduler, task migrasi), ALB HTTPS (TLS 1.2+), alarm dasar |
| `envs/staging` | Komposisi untuk staging |

## Prinsip

- **Tidak ada nilai secret di Terraform.** Terraform hanya membuat wadah secret; nilainya diisi operator. Pengecualian: auth token ElastiCache (wajib saat dibuat) ada di state, dan state terenkripsi KMS.
- Password master database dibuat dan dirotasi oleh RDS di Secrets Manager.
- Provider menolak akun selain `aws_account_id` (`allowed_account_ids`).
- Image ECR immutable dengan tag git SHA.
- Database dan cache tidak punya rute ke internet, dan hanya menerima koneksi dari security group task aplikasi.

## Penerapan pertama (staging)

Butuh: Terraform ≥ 1.10, AWS CLI, Docker, akun AWS staging, dan domain beserta sertifikat ACM di `ap-southeast-3`.

1. **State bucket** (sekali per akun):
   ```bash
   cd infra/terraform/bootstrap
   terraform init && terraform apply -var state_bucket_name=<org>-tfstate-<account-id>
   ```
2. **Konfigurasi staging:** salin `backend.hcl.example` → `backend.hcl` dan `terraform.tfvars.example` → `terraform.tfvars`, lalu isi. Kedua file di-ignore git.
3. **Image awal:** `terraform apply -target=module.app.aws_ecr_repository.this`, lalu build dan push dua image dengan tag git SHA:
   ```bash
   docker build -f backend/docker/Dockerfile --target app -t <ecr>/platform-staging/app:<sha> backend
   docker build -f backend/docker/Dockerfile --target web -t <ecr>/platform-staging/web:<sha> backend
   ```
4. **Infrastruktur:** `terraform init -backend-config=backend.hcl && terraform plan -out plan && terraform apply plan`.
5. **Isi secret** (sekali; nilai tidak pernah masuk git atau state):
   ```bash
   php artisan key:generate --show            # → <name>/app-key
   php artisan crypto:generate-key k1         # sekali per kelas → <name>/field-keys/<kelas>
   aws secretsmanager put-secret-value --secret-id platform-staging/app-key --secret-string '<nilai>'
   ```
   Setelah itu, restart service ECS agar secret terbaca.
6. **Migrasi:** jalankan task `platform-staging-migrate` dengan `aws ecs run-task` (subnet private dan security group task dari output).
7. **DNS:** arahkan `domain_name` ke `alb_dns_name`.

Jangan menjalankan seeder demo di staging bersama data pengguna nyata. `DraftPolicyDocumentSeeder` menolak berjalan di production, tetapi tetap berjalan di staging.

## Celah yang diketahui (harus ditutup sebelum produksi)

| Celah | Dampak | Rencana |
|---|---|---|
| Aplikasi memakai user master database | Hak terlalu luas. Setelah RDS merotasi password (default 7 hari), koneksi baru dari task yang sedang berjalan gagal sampai task di-restart | Buat role DB aplikasi khusus (IAM auth sudah diaktifkan) saat pemisahan skema `clinical`/`finance` |
| Kunci field berasal dari Secrets Manager, belum envelope encryption langsung via KMS API | Tetap terenkripsi KMS saat disimpan, tetapi kunci data terbaca utuh oleh task | Evaluasi KMS `GenerateDataKey` per kelas; format ciphertext `fe1:<keyId>` sudah mendukung migrasi |
| Belum ada WAF, ALB access log, CloudTrail, GuardDuty, AWS Config, Backup lintas akun | Deteksi dan forensik terbatas | Tambahkan di level akun/organisasi (biasanya landing zone terpisah) |
| Satu NAT gateway di staging | Satu AZ gagal = task kehilangan internet keluar | Produksi: `single_nat_gateway = false` |
| Paket `league/flysystem-aws-s3-v3` belum terpasang | Upload belum bisa ke S3 | Saat fitur upload dibangun |
| Belum ada pipeline deploy (build → push → migrate → update service) | Deploy manual | Workflow deploy GitHub Actions dengan OIDC (tanpa access key permanen) |
| Lokasi backup lintas region | Menunggu kajian lokalisasi data (D-04/R-L6) | Backup hanya di Jakarta sampai ada keputusan |
