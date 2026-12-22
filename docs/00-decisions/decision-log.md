# Decision Log

Catatan keputusan pemilik produk. Setiap entri bersifat final sampai digantikan oleh entri baru yang merujuknya.

## DL-001

- **Tanggal:** 22 Desember 2026
- **Diputuskan oleh:** Pemilik produk
- **Keputusan:** Lingkup MVP disetujui sesuai [PRD §4.2](../01-product/PRD.md):
  - Negara: **Indonesia saja** (arsitektur tetap multi-negara).
  - Usia: **18+ saja**. Pengguna di bawah umur & akun guardian ditunda.
  - Profesional: **psikolog & konselor**. **Psikiater ditunda.**
  - Konsultasi: chat, voice, dan video terjadwal. Instant consultation ditunda.
  - Pembayaran: bayar per sesi lewat gateway berizin. Wallet, subscription, dan paket kredit ditunda.
  - Payout: pengajuan manual dengan persetujuan finance.
  - Konten: artikel editorial. Video, forum, progress tracking, dan rekomendasi ditunda.
  - Krisis: informasi darurat per negara, pelaporan insiden, review manusia. Eskalasi on-duty ditunda.
- **Menutup:** D-01, D-02.
- **Dampak pada desain:**
  - Konfigurasi negara aktif hanya `ID`; registrasi menolak DOB < 18 tahun. Tabel `guardian_relationships` tetap dirancang tetapi tidak dimigrasi/diaktifkan di MVP.
  - Kategori `psychiatrist` ada di data master tetapi berstatus nonaktif (feature flag `professional_category.psychiatrist = off`).
  - Fitur yang ditunda disembunyikan di balik feature flag, bukan dibangun setengah jadi.
- **Catatan DL-001:** Keputusan ini tidak menggantikan opini hukum. Jika kajian hukum (D-04) menemukan bahwa model marketplace psikolog/konselor pun wajib berizin, lingkup ditinjau ulang.

## DL-002

- **Tanggal:** 22 Desember 2026
- **Diputuskan oleh:** Pemilik produk (menerima rekomendasi tim)
- **Menutup:** D-03, D-05, D-10, D-16.

| ID | Keputusan | Dampak pada desain |
|---|---|---|
| D-03 | **Dua aplikasi store** (klien & profesional) dari satu workspace Flutter | ADR-0002 berstatus *Diterima*. Dua bundle ID, dua listing App Store & Play, dua pipeline rilis; paket bersama di `mobile/packages/`. |
| D-05 | **Hibrida:** platform menanggung fee QRIS & VA; klien menanggung fee kartu kredit/debit & metode internasional, ditampilkan sebagai baris "Biaya layanan pembayaran" sebelum konfirmasi | Kolom `fee_bearer` (`platform`/`client`) per metode pembayaran per negara di konfigurasi admin, bukan hard-code. Profesional selalu menerima 90% dari harga konsultasi. Dicatat di ledger: fee yang ditanggung platform → akun 5100; fee yang dibayar klien → akun 4200 & 5100. |
| D-10 | **Hyperscaler region Jakarta** untuk produksi Indonesia | Penyedia spesifik (mis. AWS ap-southeast-3 atau GCP asia-southeast2) dipilih di awal Phase 3 berdasarkan ketersediaan layanan managed, KMS, dan harga. Backup lintas region tetap mengikuti hasil kajian lokalisasi data (D-04/R-L6). |
| D-16 | **Masa sengketa 3 hari** setelah sesi selesai sebelum dana profesional berstatus `available` | Nilai awal `settlement.dispute_window_days = 3` di `system_settings` per negara; dapat diubah admin dengan audit log. |

- **Celah yang ditemukan saat mencatat:** rekomendasi D-05 tidak menyebut **e-wallet** (GoPay, OVO, DANA, ShopeePay), yang biayanya biasanya di antara QRIS dan kartu. Dicatat sebagai keputusan baru **D-21**, menunggu penawaran tertulis gateway (D-13). Sampai diputuskan, sistem tetap mendukung kedua opsi lewat konfigurasi.

## DL-003

- **Tanggal:** 22 Desember 2026
- **Diputuskan oleh:** Pemilik produk
- **Menutup:** pemilihan penyedia untuk D-10.
- **Keputusan:** **AWS, region Asia Pacific (Jakarta) `ap-southeast-3`** untuk staging dan produksi Indonesia.
- **Dampak pada desain:**
  - Infrastruktur sebagai kode dengan Terraform di `infra/terraform/` (state di S3 dengan lockfile native, terenkripsi KMS).
  - Komputasi: ECS Fargate (web, worker antrean, scheduler) di belakang Application Load Balancer; image di ECR.
  - Data: RDS for PostgreSQL 17 (Multi-AZ di produksi), ElastiCache (Valkey) untuk Redis, S3 privat untuk berkas.
  - Rahasia & kunci: Secrets Manager untuk kredensial; satu KMS key per kelas data (personal, clinical, messages, identity_docs, finance) yang membungkus kunci enkripsi field aplikasi.
  - Observability awal: CloudWatch Logs + alarm dasar; tracing (OpenTelemetry) menyusul.
- **Yang belum diverifikasi:** ketersediaan setiap versi engine dan tipe instans di `ap-southeast-3` perlu dicek saat `terraform plan` pertama di akun AWS yang sebenarnya. Lokasi backup lintas region tetap menunggu kajian lokalisasi data (D-04/R-L6); sampai itu, backup hanya di region Jakarta.

## DL-004

- **Tanggal:** 22 Desember 2026
- **Diputuskan oleh:** Pemilik produk (menerima rekomendasi tim)
- **Menutup:** D-09 (sementara, lihat catatan), D-19. **Tidak menutup** D-08.

| ID | Keputusan | Dampak pada desain |
|---|---|---|
| D-09 | **LiveKit** untuk suara/video, di balik adapter `RtcProvider` | Backend menerbitkan token akses LiveKit (JWT HS256, berlaku singkat, satu room per sesi) dan menerima webhook bertanda tangan untuk mencatat join/leave. Target: LiveKit self-host di AWS `ap-southeast-3` agar media tidak keluar Indonesia; LiveKit Cloud hanya setelah kajian transfer data (PRV-09). PoC kualitas jaringan Indonesia tetap perlu dilakukan sebelum produksi; vendor bisa diganti lewat adapter. |
| D-19 | **Isi chat tidak disimpan di perangkat** | Aplikasi mengambil pesan dari server dan menyimpannya hanya di memori selama layar terbuka. Riwayat butuh koneksi. Tidak ada database lokal untuk pesan. |
| — | **Konfirmasi janji selama Phase 5** (sebelum ada pembayaran) | Perintah `booking:confirm-for-testing` hanya untuk environment `local`, `testing`, `staging`; ditolak di produksi. Alur nyata (bayar → terkonfirmasi) dibangun di Phase 6. |
| D-08 | **Clinical Lead belum ada** | Mekanisme keselamatan dibangun (kontak darurat terverifikasi, insiden, laporan), tetapi **tidak ada isi klinis yang dikarang**. Flag `safety.procedures_approved` = mati sampai prosedur disahkan; selama mati, critical test #16 tidak boleh dinyatakan lulus dan fitur konsultasi tidak boleh dirilis ke pengguna nyata. |
