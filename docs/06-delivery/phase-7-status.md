# Phase 7 — Admin: Status

Tanggal: 23 Des 2026. **Backend & panel admin Phase 7 selesai dan teruji lokal. Gerbang keluar Phase 7 ("matriks permission teruji otomatis") terpenuhi secara lokal** lewat `PermissionMatrixTest`. Layar Flutter (review, pembayaran) belum dibuat.

Keputusan yang dipakai: [DL-006](../00-decisions/decision-log.md) (break-glass selalu dengan persetujuan orang kedua, review langsung tampil & anonim, ekspor CSV, backend + admin dulu).

## Selesai & terverifikasi lokal
Diuji di **SQLite dan PostgreSQL 17**. Hasil terakhir: **285 test; PostgreSQL 284 lulus / 1 skip, SQLite 281 lulus / 4 skip**. PHPStan level 6: 0 error. Pint bersih. OpenAPI diekspor ulang (4 path baru).

| Area | Isi |
|---|---|
| Break-glass (12.10) | Clinical Safety Officer mengajukan akses ke **satu sesi** dengan kategori + alasan (min. 20 karakter); pemegang `break_glass.approve` yang **bukan** pengaju menyetujui/menolak (four-eyes, juga CHECK di PostgreSQL). Grant read-only 60 menit (setting), hanya untuk pengaju; penyetuju tidak bisa membuka isi. Modul pemilik data (Consultation, Clinical) memeriksa grant **dan** permission pada setiap akses, sehingga officer yang dicabut role-nya langsung kehilangan akses. Setiap pembukaan diaudit tanpa isi; bisa diakhiri lebih awal; laporan CSV (tanpa alasan/isi) untuk tinjauan mingguan. Tidak ada jalur darurat tanpa persetujuan |
| Review (#11) | Klien memberi rating 1–5 + komentar opsional untuk janji **selesai**, maks. 14 hari, satu kali, tidak bisa diubah/dihapus. Publik: anonim ("Klien terverifikasi"), hanya bulan penulisan; rata-rata & jumlah tampil di profil dan hasil pencarian. Profesional melihat ulasannya (termasuk yang disembunyikan + alasannya) dan bisa melaporkan; moderator menyembunyikan/menampilkan lagi dengan alasan; ulasan tersembunyi keluar dari rata-rata |
| Dashboard (12.1) | Widget per peran: operasional (bookings.view), verifikasi, keuangan (30 hari, pencairan & refund manual menunggu), keselamatan (insiden terbuka; break-glass menunggu untuk penyetuju), moderasi. Hanya angka, tanpa nama/isi |
| Janji temu (12.4) | Daftar read-only untuk admin & CS: status, waktu, metode, harga, nama publik profesional. **Tanpa** identitas klien dan teks alasan batal |
| Konfigurasi (12.8) | Pengaturan sistem & feature flag dengan aturan ubah: `safety.*` terkunci, uang/hukum/break-glass hanya super admin, sisanya admin. Nilai baru harus bertipe sama; alasan wajib; diaudit |
| Laporan & ekspor (12.9) | CSV dari panel: pembayaran, pencairan (4 digit rekening saja), neraca saldo ledger per periode, janji temu, break-glass, audit log (tanpa konteks). Perlindungan *CSV injection*, BOM UTF-8 untuk Excel, maks. 50.000 baris, setiap ekspor diaudit |
| Matriks permission (gerbang keluar) | Test otomatis: 16 resource × 10 role persis sesuai [permission-matrix.md](../03-security/permission-matrix.md); tidak ada delete/edit langsung (1 pengecualian tercatat); tidak ada resource admin untuk data klinis; setiap route API wajib token kecuali daftar publik yang tercatat; permission per role persis seperti dokumen |

## Belum / di luar Phase 7 ini
| Item | Alasan / rencana |
|---|---|
| Layar Flutter (review, pembayaran Phase 6, pendapatan & withdrawal profesional) | Sesuai keputusan "backend + admin dulu" |
| Konten/artikel (12.6) & moderasi komunitas (12.7) | Modul Content/Community belum ada (Phase 8) |
| Panel terpisah `/finance`, `/clinical` | Usulan 💡 arsitektur; saat ini satu panel dengan pembatasan per permission yang diuji. Bisa dipisah saat hardening |
| Notifikasi break-glass ke DPO & Clinical Lead | Belum ada modul notifikasi; sementara log peringatan + audit |
| Pemberitahuan ke pengguna saat break-glass | Menunggu kajian hukum ⚖️ |
| SOP darurat break-glass | Butuh Clinical Lead (D-08); sampai itu tidak ada akses tanpa persetujuan |
| Ekspor Excel (.xlsx) | Diputuskan CSV saja |
| Uji sandbox Xendit (exit gate Phase 6) | Masih menunggu kunci sandbox |

## Asumsi yang perlu dikonfirmasi (🔶)
| Setting | Nilai sementara |
|---|---|
| `break_glass.grant_minutes` | 60 |
| `reviews.window_days` | 14 |
| Panjang komentar ulasan | maks. 1.000 karakter |
| Batas baris ekspor | 50.000 |
