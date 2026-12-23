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

## DL-005

- **Tanggal:** 23 Desember 2026
- **Diputuskan oleh:** Pemilik produk (menerima rekomendasi tim)
- **Menutup sementara:** D-13 (untuk sandbox), D-07, D-17. **Tidak menutup:** D-06 (pajak), D-14 (nama merchant), D-21 (fee e-wallet).

| ID | Keputusan | Dampak pada desain |
|---|---|---|
| D-13 | **Xendit** sebagai gateway pertama, di balik adapter `PaymentGateway` | Pembayaran klien memakai **Payment Sessions** (`POST /sessions`, mode `PAYMENT_LINK`) — API Invoice lama sudah digantikan menurut dokumentasi Xendit (dicek 23 Des 2026). Webhook diverifikasi dengan header `x-callback-token` (perbandingan waktu-konstan) lalu status **selalu diambil ulang** lewat `GET /sessions/{id}`. Refund lewat `POST /v3/refunds` memakai `payment_id`; metode yang tidak didukung refund API (mis. Virtual Account, tidak tercantum) jatuh ke refund manual oleh finance. Pilihan masih bisa diganti setelah penawaran tertulis. |
| — | **Pencairan (withdrawal) diproses manual** oleh finance (transfer bank + nomor referensi) lewat `ManualPayoutGateway` | Dokumentasi Payouts v3 Xendit tidak mencantumkan cara mengisi kode bank Indonesia (`routing_type_1/routing_value_1`), sehingga adapter Xendit Payout **tidak dibuat** sampai dicek di sandbox. |
| D-07 | **Usulan business-model §7** dipakai sebagai aturan awal | Batal oleh klien ≥ 24 jam → refund 100%; < 24 jam → 50% (bagian yang ditahan dibagi 90:10 seperti biasa); klien tidak hadir → 0%; profesional batal/tidak hadir → 100%; gangguan teknis → refund manual oleh finance. Batas jam dan persentase disimpan di `system_settings` (🔶 asumsi sampai disahkan PO dan Clinical Lead). Sesi yang diakhiri karena **keselamatan** tidak dikenai penalti: dana profesional **tidak dirilis otomatis** dan ditandai untuk ditinjau. |
| D-17 | **Minimum Rp100.000, gratis 1×/minggu** | Disimpan di `system_settings` per negara. Biaya untuk penarikan kedua dalam seminggu **belum diputuskan**, jadi penarikan kedua dalam 7 hari ditolak (bukan dikenai biaya karangan). |

- **Belum ditentukan dan tidak dikarang:** pajak (D-06) — tidak ada baris pajak; akun 2300 disiapkan tetapi tidak dipakai. Fee gateway per metode baru diketahui dari laporan settlement, sehingga dicatat saat settlement dibukukan, bukan saat pembayaran.

## DL-006

- **Tanggal:** 23 Desember 2026
- **Diputuskan oleh:** Pemilik produk (menerima rekomendasi tim)
- **Cakupan:** Phase 7 (admin, laporan, break-glass, review). Tidak menutup D-08 (Clinical Lead) maupun D-12 (retensi).

| Topik | Keputusan | Dampak pada desain |
|---|---|---|
| Break-glass | **Selalu butuh persetujuan orang kedua; tidak ada jalur darurat** sampai SOP darurat disahkan Clinical Lead | Clinical Safety Officer mengajukan akses ke **satu sesi konsultasi** dengan kategori + alasan; pemegang `break_glass.approve` (Super Admin) yang **bukan** pengaju menyetujui atau menolak. Grant read-only, berlaku 60 menit (setting), hanya untuk pengaju. Setiap pembukaan pesan/catatan diaudit. Penyetuju tidak mendapat akses ke isi. Pemberitahuan ke pengguna menunggu kajian hukum ⚖️ (tidak dikirim) |
| Review (#11) | **Langsung tampil, anonim** | Rating 1–5 + komentar opsional (maks. 1.000 karakter) dari klien untuk janji yang selesai, paling lambat 14 hari (setting), satu review per janji, tidak bisa diubah. Tampil sebagai "Klien terverifikasi". Moderator dapat menyembunyikan dengan alasan; profesional dapat melaporkan review. Review tersembunyi tidak dihitung di rata-rata |
| Ekspor | **CSV saja** | Ekspor dari panel admin, tidak pernah memuat data klinis, identitas klien, atau nomor rekening lengkap; setiap ekspor diaudit; perlindungan *CSV injection* |
| Cakupan | **Backend + admin dulu** | Layar Flutter (pembayaran Phase 6, review) menyusul |

## DL-007

- **Tanggal:** 23 Desember 2026
- **Diputuskan oleh:** Pemilik produk (menerima rekomendasi tim)
- **Cakupan:** Phase 8 diganti urutannya: **tutup celah P0 MVP dulu** (notifikasi & pengingat, artikel, hak subjek data, reschedule). Fitur Phase 8 yang bergantung hukum (subscription, paket, guardian/anak, eKYC) tetap menunggu. Tidak menutup D-12 (retensi).

| Topik | Keputusan | Dampak pada desain |
|---|---|---|
| Hapus akun (PRV-05) | **Anonimkan, simpan yang wajib** | Permintaan → akun `pending_deletion`, semua sesi login dicabut, masa tenggang 14 hari (bisa dibatalkan dengan login lalu membatalkan). Setelah itu: email/telepon/nama/tanggal lahir dianonimkan, login ditutup, perangkat & notifikasi dihapus, komentar ulasan disembunyikan. **Tetap disimpan** dengan akses dibatasi: ledger & transaksi keuangan, catatan klinis & pesan konsultasi, audit log, riwayat persetujuan — sampai masa retensi (D-12) diputuskan. Pengguna diberi tahu apa yang tidak dihapus dan alasannya. Ditolak bila masih ada janji mendatang yang terkonfirmasi atau (profesional) saldo/pencairan terbuka |
| Push (9.1) | **Adapter + driver log** | FCM HTTP v1 di balik adapter `PushGateway`; tanpa kredensial Firebase, push hanya dicatat di log. Template push **tidak boleh** memuat placeholder (tidak ada nama, waktu, atau informasi kesehatan); email memakai subjek netral |

## DL-008

- **Tanggal:** 23 Desember 2026
- **Diputuskan oleh:** Pemilik produk
- **Topik:** Pengecualian sementara di `composer audit` untuk advisory openspout

| Hal | Isi |
|---|---|
| Advisory | `PKSA-fzw3-cjhk-3239` / [GHSA-84qc-g7hh-cwgg](https://github.com/openspout/openspout/security/advisories/GHSA-84qc-g7hh-cwgg): pembaca ODS/XLSX openspout bisa kehabisan memori saat membaca file yang sengaja dirusak (DoS). Versi terdampak `>=3.4.0, <=5.16.0`; diperbaiki di 5.16.1 |
| Kenapa tidak diperbarui | `openspout/openspout` hanya dibawa Filament 5.12.7 (`filament/actions` mewajibkan `^4.23`); belum ada rilis 4.x yang diperbaiki |
| Kenapa risikonya kecil | Aplikasi tidak pernah membaca file ODS/XLSX: tidak ada fitur impor Filament, dan ekspor CSV memakai kode sendiri (`CsvExport`), bukan openspout |
| Keputusan | Advisory ini saja diabaikan lewat `config.audit.ignore` di `backend/composer.json`, dengan alasan tertulis. Advisory lain tetap menggagalkan CI |
| Syarat pencabutan | Hapus pengecualian begitu Filament mengizinkan openspout ≥ 5.16.1 atau openspout merilis 4.x yang diperbaiki. **Jangan** menambah fitur impor file ODS/XLSX selama pengecualian ini ada |
