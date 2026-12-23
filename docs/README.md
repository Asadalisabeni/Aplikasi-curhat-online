# Dokumentasi Platform Konsultasi Kesehatan Mental Global

**Tahap saat ini:** PHASE 4 — CORE MARKETPLACE (backend selesai, layar Flutter belum). Keputusan: DL-001–DL-003.
**Tanggal penyusunan:** 22 Desember 2026
**Status:** Backend Phase 3–8 teruji lokal di SQLite dan PostgreSQL 17; skeleton Flutter teruji lokal; Terraform lolos `validate`. CI GitHub Actions hijau untuk commit Phase 7; Phase 8 belum di-commit. Pembayaran memakai gateway *fake*; Xendit belum diuji di sandbox. Belum ada deployment. Lihat [phase-8-status](06-delivery/phase-8-status.md), [phase-7-status](06-delivery/phase-7-status.md), [phase-6-status](06-delivery/phase-6-status.md), [phase-5-status](06-delivery/phase-5-status.md), [phase-4-status](06-delivery/phase-4-status.md) dan [critical business tests](07-testing/critical-business-tests.md).

> Nama produk belum ditetapkan. Di seluruh dokumen dipakai nama kerja **"Platform"**. Alternatif nama ada di [05-design/uiux-and-branding.md](05-design/uiux-and-branding.md).

## Konvensi label

Setiap pernyataan penting diberi salah satu label berikut:

| Label | Arti |
|---|---|
| ✅ **DISEPAKATI** | Berasal langsung dari master prompt pemilik produk. |
| 💡 **REKOMENDASI** | Usulan teknis tim. Boleh diubah dengan alasan. |
| 🔶 **ASUMSI** | Dipakai sementara agar desain bisa berjalan. Harus dikonfirmasi. |
| ❓ **PERLU KEPUTUSAN** | Tidak bisa diputuskan tim; harus diputuskan pemilik produk (dan sering kali penasihat hukum/klinis). Semua dikumpulkan di [00-decisions/open-decisions.md](00-decisions/open-decisions.md). |
| ⚖️ **PERLU VERIFIKASI HUKUM** | Klaim regulasi yang belum dikonfirmasi penasihat hukum berlisensi. Dokumen ini **bukan** opini hukum. |

## Daftar dokumen (16 deliverable tahap pertama)

| # | Deliverable | File |
|---|---|---|
| 1 | Product Requirement Document | [01-product/PRD.md](01-product/PRD.md) |
| 2 | Business Model Specification | [01-product/business-model.md](01-product/business-model.md) |
| 3 | Feature Breakdown Structure | [01-product/feature-breakdown.md](01-product/feature-breakdown.md) |
| 4 | User Journey seluruh role | [01-product/user-journeys.md](01-product/user-journeys.md) |
| 5 | Application Architecture | [02-architecture/application-architecture.md](02-architecture/application-architecture.md) |
| 6 | Technology Architecture | [02-architecture/technology-architecture.md](02-architecture/technology-architecture.md) |
| 7 | Database ERD | [02-architecture/database-erd.md](02-architecture/database-erd.md) |
| 8 | API Architecture | [02-architecture/api-architecture.md](02-architecture/api-architecture.md) |
| 9 | Security Architecture | [03-security/security-architecture.md](03-security/security-architecture.md) |
| 10 | Privacy & Clinical Safety Requirements | [03-security/privacy-and-clinical-safety.md](03-security/privacy-and-clinical-safety.md) |
| 11 | Payment & Commission Architecture | [04-payments/payment-and-commission.md](04-payments/payment-and-commission.md) |
| 12 | UI/UX Development Plan (+ branding) | [05-design/uiux-and-branding.md](05-design/uiux-and-branding.md) |
| 13 | Development Roadmap | [06-delivery/roadmap.md](06-delivery/roadmap.md) |
| 14 | Project Folder Structure | [06-delivery/folder-structure.md](06-delivery/folder-structure.md) |
| 15 | Risk Assessment | [06-delivery/risk-assessment.md](06-delivery/risk-assessment.md) |
| 16 | Estimated Infrastructure & Operational Costs | [06-delivery/cost-estimate.md](06-delivery/cost-estimate.md) |

Pendukung:

- [00-decisions/open-decisions.md](00-decisions/open-decisions.md) — semua keputusan yang menunggu pemilik produk.
- [environment-setup.md](environment-setup.md) — setup lokal.
- [06-delivery/phase-3-status.md](06-delivery/phase-3-status.md) — status Phase 3.
- [api/openapi.json](api/openapi.json) — OpenAPI 3.1 hasil generate dari kode.
- [00-decisions/decision-log.md](00-decisions/decision-log.md) — keputusan yang sudah diambil (DL-001: lingkup MVP disetujui 22 Des 2026).
- [00-decisions/adr/](00-decisions/adr/) — Architecture Decision Records.
- [research/sources.md](research/sources.md) — sumber riset beserta tanggal verifikasi dan tingkat keyakinan.

## Struktur dokumentasi tahap berikutnya

Dokumen berikut diminta master prompt (bagian 18) dan akan dibuat saat fase terkait dimulai, bukan sekarang, agar tidak ditulis sebelum ada implementasi yang didokumentasikan:

`database/`, `api/` (OpenAPI hasil generate), `deployment/`, `environment-setup.md`, `payment-integration-guide.md`, `testing/`, `manuals/user.md`, `manuals/professional.md`, `manuals/admin.md`.
