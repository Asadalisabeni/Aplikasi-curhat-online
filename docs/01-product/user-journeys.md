# User Journeys — Seluruh Role

Format: tahapan → aksi → titik sentuh → risiko/emosi → kebutuhan desain.

## A. Client / User

```mermaid
flowchart LR
  A[Install & onboarding] --> B[Register + OTP]
  B --> C[Usia & persetujuan]
  C --> D[Cari profesional]
  D --> E[Lihat profil]
  E --> F[Pilih slot & metode]
  F --> G[Ringkasan harga lengkap]
  G --> H[Bayar]
  H -->|webhook sukses| I[Booking terkonfirmasi]
  I --> J[Pengingat]
  J --> K[Masuk ruang konsultasi]
  K --> L[Sesi selesai]
  L --> M[Review & ringkasan]
  K -.->|kapan saja| X[Bantuan darurat]
```

| Tahap | Aksi | Risiko / emosi | Kebutuhan desain |
|---|---|---|---|
| Onboarding | 3 layar: apa layanan ini, batas layanan (bukan layanan darurat), privasi | Ragu, malu | Bahasa hangat, tautan bantuan darurat sudah terlihat sejak onboarding |
| Registrasi | Email/telepon, OTP, DOB, negara | Khawatir data | Jelaskan *kenapa* tiap data diminta |
| Persetujuan | Syarat, kebijakan privasi, persetujuan pemrosesan data kesehatan (terpisah, eksplisit) | Lelah membaca | Ringkasan berlapis + teks lengkap |
| Cari | Filter, lihat badge "Terverifikasi" | Bingung memilih | Penjelasan perbedaan psikolog/konselor/psikiater |
| Booking | Pilih slot (zona waktu lokal), metode, pseudonym | Takut salah jadwal | Tampilkan zona waktu klien & profesional |
| Bayar | Pilih metode, lihat total final | Takut double charge | Status pembayaran jelas, satu tombol, idempoten |
| Menunggu | Pengingat, siapkan perangkat | Cemas | Cek kamera/mikrofon/koneksi sebelum sesi |
| Sesi | Chat/voice/video | Rentan | UI tenang, tombol darurat tidak mengganggu tapi selalu ada |
| Pasca sesi | Rating, review, ringkasan (jika dibagikan), booking lanjutan | — | Review opsional, tidak memaksa |
| Masalah | Refund, laporan, support | Frustrasi | Status refund transparan |

Alur alternatif: pembayaran gagal/kedaluwarsa (slot dilepas), profesional menolak (refund otomatis + saran profesional lain), koneksi putus (rejoin, sisa waktu dipertahankan), klien mengungkap risiko krisis (lihat bagian F).

## B. Professional

| Tahap | Aksi | Kebutuhan |
|---|---|---|
| Daftar | Data pribadi, kategori, pendidikan, STR/SILP/lisensi, yurisdiksi, bahasa, spesialisasi, rekening, dokumen | Simpan draf per langkah; daftar dokumen tergantung kategori & negara |
| Menunggu verifikasi | Lihat status & alasan penolakan | Estimasi waktu; perbaiki dokumen tanpa daftar ulang |
| Approved | Lengkapi profil publik, harga, jadwal | Pratinjau profil seperti dilihat klien |
| Operasional | Terima/tolak booking, mulai sesi, catatan klinis, ringkasan, lapor insiden | Kalender jelas, notifikasi tepat waktu |
| Pendapatan | Lihat bruto, komisi, neto, pending/available | Rincian per transaksi sama persis dengan ledger |
| Withdrawal | Ajukan, lacak status, lihat referensi | Nomor referensi & bukti transfer |
| Kedaluwarsa dokumen | Pengingat → unggah ulang | Jika lewat: status Expired, booking baru diblokir, booking lama ❓ (D-11) |

## C. Guardian (fase lanjut, G)

1. Diundang oleh pengguna di bawah umur atau mendaftar lebih dulu lalu menautkan anak.
2. Verifikasi relasi (metode ⚖️ ❓).
3. Memberi persetujuan layanan & pembayaran.
4. Melihat jadwal & tagihan; **tidak** melihat isi sesi kecuali diwajibkan hukum/kebijakan klinis.
5. Dapat mencabut persetujuan (dengan alur klinis untuk sesi berjalan).

## D. Administrator
Login (MFA) → overview → menangani akun (suspend/ban dengan alasan) → konfigurasi negara/kategori/kebijakan → meninjau audit. Tidak ada akses ke pesan & catatan klinis.

## E. Finance Administrator
Rekonsiliasi harian (laporan selisih gateway vs ledger) → tinjau refund & chargeback → tinjau withdrawal (cek saldo available, data rekening, red flag) → approve → proses payout → lampirkan referensi settlement → tutup. Setiap aksi butuh alasan & tercatat.

## F. Alur krisis (lintas role)

```mermaid
flowchart TD
  S[Sinyal risiko] --> A{Sumber}
  A -->|Klien menekan Bantuan| B[Tampilkan kontak darurat negara + opsi hubungi]
  A -->|Profesional menilai risiko dalam sesi| C[Profesional ikuti protokol klinis yang disahkan]
  A -->|Indikator kata kunci di chat| D[Tandai untuk review manusia; tidak ada aksi otomatis ke klien selain info bantuan]
  C --> E[Buat incident record]
  D --> E
  B --> E2[Catat event minimal, tanpa isi]
  E --> F[Clinical Safety Officer meninjau]
  F --> G{Perlu tindak lanjut?}
  G -->|Ya| H[Tindakan sesuai SOP: kontak darurat, rujukan, laporan wajib sesuai hukum]
  G -->|Tidak| I[Tutup dengan catatan]
```

## G. Professional Verification Officer
Antrean aplikasi → buka dokumen (viewer terproteksi, watermark, tanpa unduh default) → cek ke registri resmi bila tersedia ⚖️ → checklist → Approve/Reject (alasan wajib)/minta revisi → set tanggal kedaluwarsa dokumen.

## H. Moderator
Antrean laporan (review, pesan yang dilaporkan, konten forum) → lihat **hanya** konten yang dilaporkan (bukan seluruh percakapan) → tindakan (hapus, peringatan, suspend) → riwayat moderasi. Laporan yang menyiratkan bahaya → eskalasi ke Clinical Safety.

## I. Customer Support
Cari tiket/akun (data terbatas: profil, status booking, status pembayaran) → bantu reschedule/refund sesuai kebijakan (pengajuan, bukan eksekusi finansial) → eskalasi ke finance/clinical.

## J. Super Administrator
Kelola role & permission, feature flag, konfigurasi kritikal (dengan four-eyes), menyetujui break-glass. Jumlah akun Super Admin minimal (≤ 2), MFA hardware key 💡.
