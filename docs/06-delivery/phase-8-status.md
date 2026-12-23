# Phase 8 — Celah P0 MVP: Status

Tanggal: 23 Des 2026. **Backend celah P0 MVP selesai dan teruji lokal:** notifikasi & pengingat sesi, artikel dengan alur editorial, hak subjek data (ekspor & hapus akun), dan reschedule. Fitur Phase 8 di roadmap yang bergantung keputusan hukum (subscription, paket, guardian/anak, eKYC) **belum** dikerjakan. Layar Flutter untuk semua ini belum dibuat.

Keputusan yang dipakai: [DL-007](../00-decisions/decision-log.md) (urutan Phase 8, hapus akun = anonimkan & simpan yang wajib, push lewat adapter + driver log).

## Selesai & terverifikasi lokal
Diuji di **SQLite dan PostgreSQL 17**. Hasil terakhir: **306 test; PostgreSQL 305 lulus / 1 skip, SQLite 302 lulus / 4 skip** (21 test baru di `tests/Feature/Phase8`). PHPStan level 6: 0 error. Pint bersih. OpenAPI diekspor ulang (70 path) dan identik untuk locale `id`/`en`.

| Area | Isi |
|---|---|
| Notifikasi (9.1, 9.2, 9.4, 9.5) | Modul `Notification`: inbox in-app (`/me/notifications`), email, push. Dikirim lewat outbox **setelah** transaksi commit, maksimal sekali per (peristiwa, pengguna, kanal). Template per bahasa & kanal, bisa diubah admin dengan alasan (diaudit). **Teks push selalu generik** ("Pemberitahuan baru"), tanpa placeholder — dicek di panel dan CHECK PostgreSQL. Tidak ada kata terkait kesehatan di template bawaan (diuji). Waktu ditampilkan di zona waktu pengguna. Akun suspend/banned/terhapus tidak menerima apa pun; akun yang menunggu penghapusan hanya menerima pemberitahuan akun |
| Pemicu | Janji terkonfirmasi, dibatalkan (setelah bayar), dijadwal ulang → klien & profesional; undangan ulasan setelah sesi selesai; refund selesai; pencairan selesai/ditolak; permintaan tinjauan artikel; salinan data siap; permintaan hapus akun |
| Pengingat sesi (5.7) | 24 jam, 1 jam, 10 menit sebelum mulai, untuk kedua pihak; scheduler tiap menit, jendela 15 menit, sekali per jadwal (reschedule memicu pengingat baru) |
| Push (9.1) | Adapter FCM HTTP v1 (service account) + driver `log`. **Default `log`**: tanpa kredensial Firebase push hanya dicatat. Token perangkat disimpan terenkripsi; token kedaluwarsa dihapus |
| Artikel (10.1, 12.6) | Modul `Content`: kategori, artikel per bahasa (opsional per negara), Markdown. Alur draft → dikirim ke **profesional terverifikasi** (bukan penulis) → disetujui / dikembalikan dengan catatan → diterbitkan admin → diarsipkan. Teks yang sudah ditinjau terkunci; artikel tidak bisa dihapus; CHECK PostgreSQL: tidak ada status approved/published tanpa peninjau tercatat. API publik: daftar, filter kategori, pencarian judul/ringkasan, detail. Profesional meninjau lewat `/pro/article-reviews` |
| Ekspor data (1.12, PRV-04) | `POST /me/data-exports` (maks. 1 per 24 jam) → file JSON dibuat lewat outbox, **terenkripsi di disk**, bisa diunduh pemiliknya selama 7 hari, lalu dihapus otomatis. Isi: akun & profil, perangkat, persetujuan, janji temu, pembayaran, ulasan, notifikasi, profil profesional. Setiap modul menyumbang datanya sendiri lewat kontrak `PersonalDataContributor` |
| Hapus akun (1.12, PRV-05) | Konfirmasi kata sandi → akun langsung ditutup (semua sesi dicabut, login ditolak), masa tenggang 14 hari (setting), bisa dibatalkan dengan email + kata sandi. Setelahnya: email/telepon/nama/tanggal lahir dianonimkan, notifikasi & perangkat & komentar ulasan dihapus, peran dicabut. **Tetap disimpan** (akses terbatas): transaksi & ledger, janji temu, konsultasi & catatan klinis, persetujuan, audit log. Ditolak bila masih ada janji mendatang atau refund berjalan; akun profesional dan staf ditutup lewat tim dukungan/administrator. Pengguna melihat apa yang disimpan dan alasannya sebelum menghapus |
| Reschedule (5.5) | Klien atau profesional (dengan alasan) memindahkan janji **terbayar** ke slot kosong lain dari profesional & layanan yang sama; harga & pembayaran tidak berubah. Default: paling lambat 24 jam sebelum mulai, 1× per janji (setting). Cek ganda tetap berlaku (kunci + constraint PostgreSQL) |

## Belum / di luar cakupan ini
| Item | Alasan / rencana |
|---|---|
| Layar Flutter (notifikasi, artikel, ekspor/hapus akun, reschedule, plus Phase 6–7) | Belum dibuat |
| Push sungguhan (FCM/APNs) | Butuh proyek Firebase + file service account; adapter belum pernah diuji ke Firebase |
| SMS/WhatsApp (9.3) | Penyedia belum dipilih; OTP SMS masih hanya ke log lokal |
| Notifikasi break-glass ke DPO & Clinical Lead | Bisa memakai modul ini, tapi penerima (DPO, Clinical Lead) belum ditunjuk |
| Akses pengguna ke isi percakapan & catatan klinis dalam ekspor | Tidak disertakan; menunggu prosedur hukum ⚖️ (dicatat di file ekspor) |
| Masa retensi & penghapusan akhir data yang disimpan (D-12) | Belum diputuskan; data wajib disimpan tanpa batas waktu sampai itu |
| Reschedule ke slot yang tumpang tindih dengan jadwal lama | Ditolak sebagai "tidak tersedia" (slot lama masih dianggap terisi); pilih slot lain |
| Bookmark artikel, video, forum (10.2–10.4) | P1/P2 |
| Fitur Phase 8 roadmap yang bergantung hukum | Menunggu keputusan PO/hukum |
| Uji sandbox Xendit (exit gate Phase 6), pengesahan prosedur krisis (D-08) | Masih terbuka |
