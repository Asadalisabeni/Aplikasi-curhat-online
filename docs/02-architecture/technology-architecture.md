# Technology Architecture

Versi diverifikasi 22 Des 2026 — lihat [sources](../research/sources.md).

## 1. Stack

| Lapisan | Pilihan | Status | Catatan |
|---|---|---|---|
| Mobile | Flutter 3.50.x / Dart 3.14 (stable) | ✅ Flutter; versi 💡 | Material 3 + design system kustom |
| Backend | Laravel 13 (PHP 8.4) | ✅ Laravel; versi 💡 | Didukung security fix s.d. Q1 2028; rencanakan upgrade ke 14 di 2027. PHP 8.4 dipilih agar siap Laravel 14 |
| Admin | Filament 5 | ✅ | Livewire 4 |
| Database | PostgreSQL (versi major terbaru yang didukung penyedia managed, min. 16) | ✅ | Gunakan skema terpisah + role DB terpisah untuk data sensitif |
| Cache/Queue | Redis (atau Valkey kompatibel) + Laravel Queue + Horizon | ✅ | Redis terpisah untuk queue vs cache 💡 |
| Realtime chat | **Laravel Reverb** (WebSocket first-party) | 💡 | Data chat tetap di DB kita (penting untuk data kesehatan) |
| Voice/Video | Penyedia WebRTC terkelola — shortlist di §3 | ❓ D-09 | |
| Push | FCM + APNs (via FCM) | ✅ | |
| Email | Penyedia transaksional (SES/Postmark/sejenis) | 💡 | |
| OTP | SMS/WhatsApp via penyedia CPaaS lokal | 💡 ❓ | WhatsApp sering lebih murah & andal di ID |
| Storage | S3-compatible, bucket terpisah per kelas data | ✅ | SSE + kunci KMS terpisah untuk dokumen identitas |
| Search | PostgreSQL full-text + trigram untuk MVP | 💡 | Pindah ke Meilisearch/OpenSearch bila > ~50rb profesional |
| API docs | OpenAPI 3.1 dihasilkan dari kode (mis. Scramble) | ✅ OpenAPI; tool 💡 | Divalidasi di CI |
| Container | Docker | ✅ | |
| CI/CD | GitHub Actions (atau GitLab CI) | 💡 | |
| Infra-as-code | Terraform/OpenTofu | 💡 | |
| Observability | OpenTelemetry → stack terkelola (Grafana Cloud/Datadog/sejenis); Sentry untuk error | 💡 | Scrubbing PII wajib |
| Secrets | Secret manager cloud (bukan file .env di server produksi) | ✅ | |

## 2. Hosting & region — ✅ DIPUTUSKAN: hyperscaler region Jakarta (D-10, [DL-002](../00-decisions/decision-log.md#dl-002))

**Penyedia: AWS, region Jakarta `ap-southeast-3`** ([DL-003](../00-decisions/decision-log.md#dl-003)). Terraform di [`infra/terraform/`](../../infra/terraform/README.md). Analisis opsi di bawah dipertahankan sebagai latar belakang.

Kriteria: region dekat pengguna Indonesia (latensi), ketersediaan managed PostgreSQL & Redis, KMS, kepatuhan lokalisasi data ⚖️ (PP 71/2019 tentang PSTE & aturan sektor kesehatan perlu dicek apakah mewajibkan data kesehatan disimpan di Indonesia).

| Opsi | Kelebihan | Kekurangan |
|---|---|---|
| Hyperscaler region Jakarta (AWS ap-southeast-3 / GCP asia-southeast2) | Data di Indonesia, layanan managed lengkap | Biaya lebih tinggi |
| Hyperscaler region Singapura | Layanan paling lengkap, harga sedikit lebih rendah | Mungkin tidak memenuhi lokalisasi data kesehatan |
| Cloud lokal Indonesia | Lokalisasi, harga rupiah | Layanan managed lebih terbatas |

Rekomendasi: **region Jakarta hyperscaler** untuk produksi Indonesia; tiap negara ekspansi dievaluasi terhadap aturan lokalisasi (arsitektur mendukung *deployment per region* dengan data residency).

## 3. Shortlist voice/video (❓ D-09, harus PoC)

| Kandidat | Model | Catatan evaluasi |
|---|---|---|
| LiveKit (Cloud atau self-host) | Open-source SFU, SDK Flutter resmi | Bisa self-host di region sendiri → kontrol data maksimal |
| Agora | Terkelola, kehadiran kuat di Asia | Perlu cek lokasi pemrosesan data & DPA |
| Daily / Vonage / lainnya | Terkelola | Bandingkan harga per menit & SDK Flutter |

Kriteria PoC (2 minggu di Phase 1 lanjutan): kualitas di jaringan 3G/4G Indonesia, SDK Flutter yang dipelihara, enkripsi (DTLS-SRTP standar; E2EE opsional), lokasi server & DPA, webhook event, harga per menit peserta, kemampuan menonaktifkan perekaman di sisi server. **Tidak memilih vendor tanpa PoC.**

## 4. Topologi deployment

```mermaid
flowchart TB
  U[Pengguna] --> CF[CDN/WAF]
  CF --> LB[Load balancer]
  LB --> W1[web pods x N]
  LB --> RV[reverb pods x N]
  W1 --> PGP[(PostgreSQL primary)]
  PGP --> PGR[(read replica)]
  W1 --> R1[(Redis cache)]
  QW[worker pods - Horizon] --> R2[(Redis queue)]
  QW --> PGP
  SC[scheduler x1] --> R2
  ADM[admin pods - akses via VPN] --> PGP
  PGP -.PITR backup.-> BK[(backup lintas zona/region)]
```

Platform kontainer: layanan container terkelola (ECS Fargate/Cloud Run/Kubernetes terkelola). Rekomendasi MVP: **container terkelola tanpa Kubernetes** untuk menekan biaya operasi; pindah ke Kubernetes bila jumlah layanan bertambah. 💡

## 5. Environment ✅

| Env | Data | Kredensial | Akses |
|---|---|---|---|
| local | seeder sintetis | sandbox | developer |
| testing (CI) | factory | mock/sandbox | CI |
| staging | sintetis, **tidak pernah** salinan produksi | sandbox gateway & RTC | tim + QA |
| production | nyata | live, di secret manager | terbatas, audit |

Akun cloud terpisah per env (minimal prod vs non-prod). Tidak ada data produksi di non-prod. Seeder demo diblokir di produksi (`app()->isProduction()` guard + CI check).

## 6. Pertimbangan versi
- Laravel 13 bug fix berakhir Q3 2027 → jadwalkan upgrade ke Laravel 14 sekitar Q2–Q3 2027.
- Flutter merilis stable ±4x setahun → kebijakan: ikuti stable N atau N−1, upgrade tiap kuartal.
- Dependabot/Renovate + `composer audit` + `flutter pub outdated` di CI.
