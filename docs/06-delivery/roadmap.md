# Development Roadmap

Estimasi durasi untuk tim inti (🔶 asumsi): 1 PM, 1 tech lead/arsitek, 2 backend Laravel, 2 Flutter, 1 UI/UX, 1 QA automation, 0,5 DevOps, 0,5 security; ditambah penasihat hukum & Clinical Lead paruh waktu. Durasi berubah bila tim berbeda. Fase bisa tumpang tindih bila tidak saling bergantung.

```mermaid
gantt
  dateFormat  YYYY-MM-DD
  title Roadmap usulan (mulai Jan 2027, asumsi)
  section Discovery & desain
  P1 Discovery + kajian hukum + PoC RTC :p1, 2027-01-04, 6w
  P2 UI/UX & branding                    :p2, after p1, 8w
  section Build MVP
  P3 Foundation                          :p3, 2027-02-15, 6w
  P4 Core marketplace                    :p4, after p3, 6w
  P5 Consultation engine                 :p5, after p4, 6w
  P6 Payment engine                      :p6, after p4, 7w
  P7 Admin & business mgmt               :p7, after p5, 4w
  section Kualitas & rilis
  P9 Security & QA (MVP)                 :p9, after p7, 5w
  P10 Deployment & soft launch           :p10, after p9, 3w
  section Pasca-MVP
  P8 Fitur tambahan                      :p8, after p10, 12w
```

Perkiraan **MVP soft launch: ± 7–8 bulan** dari mulai Phase 1, **dengan syarat** keputusan pemblokir (D-01, D-02, D-05, D-08, D-09, D-13) diambil di 6 minggu pertama dan kajian hukum tidak menemukan hambatan perizinan besar.

## Fase, keluaran, dan gerbang keluar

| Fase | Keluaran utama | Gerbang keluar (exit criteria) |
|---|---|---|
| **1 Discovery** (sekarang) | 16 dokumen ini; kajian hukum (PSE, telemedisin, layanan psikologi, PDP, pembayaran, pajak); PoC 2 vendor RTC; penawaran tertulis gateway | PO menyetujui lingkup MVP & keputusan pemblokir; opini hukum tertulis tersedia |
| **2 UI/UX** | Brand terpilih, design system, hi-fi, prototype teruji | Alur utama lolos uji usabilitas; checklist a11y lulus |
| **3 Foundation** | Monorepo, Docker dev env, CI/CD, Laravel modul kosong + arch test, auth/RBAC/MFA, audit log, Filament skeleton, Flutter skeleton + design system, OpenAPI, logging/monitoring, staging | Test auth & otorisasi hijau; deploy staging otomatis |
| **4 Core marketplace** | Registrasi & verifikasi profesional, discovery, availability, scheduled booking dengan exclusion constraint | Critical test #1–#6 hijau |
| **5 Consultation** | Chat (Reverb), voice/video, room & token, notifikasi, riwayat, catatan klinis, ringkasan, fitur keselamatan P0 | Critical test #10, #15, #16 hijau; prosedur krisis disahkan Clinical Lead |
| **6 Payment** | Adapter gateway, webhook, ledger, komisi, earnings, withdrawal, refund, rekonsiliasi | Critical test #7–#9, #12–#14 hijau; rekonsiliasi sandbox 0 selisih |
| **7 Admin** | Dashboard Filament lengkap, laporan, ekspor, break-glass | Matriks permission teruji otomatis |
| **8 Tambahan** | Subscription/paket (setelah hukum), konten video, komunitas + moderasi, progress, rekomendasi, analitik lanjut, instant consultation, guardian/minor | Per fitur sesuai DoD |
| **9 Security & QA** | Functional, integration, API, security (pentest pihak ketiga), payment, load, a11y, Android/iOS device matrix, permission, privacy validation (DPIA) | Tidak ada temuan critical/high terbuka; semua 16 critical business test hijau |
| **10 Deployment** | Produksi, domain, SSL, backup teruji, monitoring, store listing, kebijakan privasi & S&K final, manual pengguna/profesional/admin | Checklist go-live ditandatangani PO, hukum, klinis, security |

**Aturan:** tidak menyatakan "siap produksi" sebelum gerbang Phase 9 lulus ✅.

## Strategi rilis
1. **Closed beta** (staging-like prod): 20–50 profesional undangan + klien undangan, gratis/disubsidi, untuk menguji alur nyata.
2. **Soft launch** Indonesia, satu kota/segmen pemasaran.
3. **GA Indonesia**.
4. **Ekspansi negara** per negara: kajian hukum → konfigurasi negara (bahasa, mata uang, gateway, verifikasi, kebijakan, darurat) → beta lokal.
