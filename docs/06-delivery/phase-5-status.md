# Phase 5 — Consultation: Status

Tanggal: 22 Des 2026. **Backend Phase 5 selesai dan teruji lokal. Phase 5 belum lulus exit gate:** critical test #16 tidak dapat dinyatakan lulus karena prosedur krisis belum disahkan Clinical Lead (D-08). Konsultasi **tidak boleh** dibuka untuk pengguna nyata.

Keputusan yang dipakai: [DL-004](../00-decisions/decision-log.md) (LiveKit di balik adapter, chat tidak disimpan di perangkat, konfirmasi khusus dev/staging, Clinical Lead belum ada).

## Selesai & terverifikasi lokal
Diuji di **SQLite dan PostgreSQL 17.12**. Hasil terakhir: **181 test; PostgreSQL 180 lulus / 1 skip, SQLite 178 lulus / 3 skip**. PHPStan level 6: 0 error. Pint bersih. OpenAPI diekspor ulang (12 path baru).

| Area | Isi |
|---|---|
| Modul `Consultation` | Sesi per janji temu; hanya klien dan profesional janji itu yang bisa melihat/masuk (lainnya, termasuk semua staf, 404). Ruang dibuka 10 menit sebelum mulai sampai 15 menit setelah selesai (🔶 setting). Masuk memindahkan janji ke `in_progress`; hanya profesional yang mengakhiri (alasan: selesai, klien tidak hadir, keselamatan, penyalahgunaan); scheduler menutup sesi yang lewat waktu |
| Chat | Teks, maks. 4.000 karakter, **isi terenkripsi** (key ring `messages`), tidak pernah masuk log/audit; `client_message_id` mencegah pesan ganda saat retry; riwayat tetap bisa dibaca peserta setelah sesi selesai; broadcast realtime lewat **Reverb** di private channel `consultation.{sessionId}` (otorisasi hanya 2 peserta, `POST /api/broadcasting/auth` dengan token Sanctum). ID pengguna tidak pernah dikirim ke lawan bicara, hanya peran |
| Suara/video | Adapter `RtcProvider` + `LiveKitProvider`: token HS256 berumur sampai jendela sesi tutup; identitas di vendor = peran (`client`/`professional`), bukan ID/email; sesi suara hanya boleh mikrofon. Tanpa konfigurasi LiveKit → 503 `rtc-unavailable` (chat tetap jalan). Webhook LiveKit diverifikasi (JWT + hash SHA-256 body), event hadir/keluar dicatat sekali |
| Modul `Clinical` | **Catatan klinis**: hanya penulisnya (profesional sesi), versi append-only, terenkripsi (`clinical`). **Ringkasan**: diubah profesional sampai dibagikan; setelah dibagikan klien bisa membaca dan isinya beku. Setiap baca/tulis diaudit tanpa isi. Sengaja **tidak ada** resource Filament |
| Modul `Safety` | Kontak darurat per negara (SAF-02): tampil hanya bila aktif, sudah diverifikasi orang, dan belum lewat tanggal tinjau 6 bulan; mengubah nama/nomor/jam membatalkan verifikasi. **Tidak ada nomor yang di-seed atau dikarang** — tabel kosong sampai diisi dan diverifikasi. Endpoint publik `GET /safety/resources` (tanpa login, bisa di-cache aplikasi) mengembalikan `procedures_approved` dari flag. Insiden oleh profesional (SAF-04) dan laporan klien (SAF-05, "bahaya segera" → kritis) terenkripsi; insiden tinggi/kritis memicu log peringatan tanpa isi |
| Admin (Filament) | Antrean insiden & kelola kontak darurat hanya untuk `clinical_safety_officer` (izin baru `safety.resources_manage`); admin umum/super admin ditolak; membuka insiden diaudit; tidak bisa meninjau laporan sendiri; insiden tidak bisa dihapus |
| Booking | Transisi `confirmed → in_progress → completed`; perintah `php artisan booking:confirm-for-testing {id}` **hanya** di local/testing/staging (ditolak di production, diaudit) karena pembayaran baru ada di Phase 6 |

## Bug yang ditemukan oleh PostgreSQL lokal (sudah diperbaiki)
Webhook LiveKit yang dikirim ulang (duplikat) memicu unique violation yang **membatalkan seluruh transaksi** di PostgreSQL (SQLite tidak). Perbaikan: insert dibungkus savepoint.

## Belum / di luar Phase 5 ini
| Item | Alasan / rencana |
|---|---|
| **Pengesahan prosedur krisis (D-08)** | Butuh Clinical Lead berlisensi. Sampai itu: flag `safety.procedures_approved` mati, #16 tidak lulus, fitur konsultasi tidak dirilis |
| Isi kontak darurat | Harus diisi dan diverifikasi manusia (menelepon langsung) lewat panel admin; tidak ada nomor dari kode |
| Layar Flutter Phase 5 | Ruang chat, panggilan LiveKit, ringkasan, layar Bantuan, laporan. Belum dibuat |
| PoC LiveKit (D-09) | Belum ada server LiveKit; token & webhook diuji terhadap format yang didokumentasikan, belum terhadap server sungguhan |
| Reverb berjalan | Paket terpasang & dikonfigurasi; server `reverb:start` belum pernah dijalankan; test memakai driver `null` |
| Notifikasi push (FCM) | Butuh kredensial; aturan: push tidak boleh berisi isi percakapan/informasi kesehatan |
| Pemanggilan petugas safety on-call | Saat ini hanya log peringatan; menunggu modul Notifikasi + prosedur |
| Retensi & penghapusan pesan/catatan | Menunggu keputusan retensi (legal) |
| Skema DB terpisah untuk data klinis | Hardening Phase 9 |
| Review (#11) | Phase 7 |

## Asumsi yang perlu dikonfirmasi (🔶)
| Setting | Nilai sementara |
|---|---|
| `consultation.join_early_minutes` | 10 |
| `consultation.join_grace_minutes` | 15 |
| Panjang pesan maks. | 4.000 karakter (`config/consultation.php`) |
| Penutupan otomatis | 15 menit setelah jadwal selesai |
