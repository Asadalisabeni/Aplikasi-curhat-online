# Product Requirement Document (PRD)

Versi 0.1 · 22 Des 2026 · Status: draf untuk ditinjau. Label: lihat [README](../README.md#konvensi-label).

## 1. Ringkasan

Marketplace digital yang menghubungkan masyarakat dengan psikolog, konselor profesional, dan psikiater terverifikasi untuk konsultasi daring (chat, suara, video) melalui aplikasi Android & iOS, dengan backend Laravel, dashboard admin Filament, dan model komisi yang dapat dikonfigurasi (default 10% platform / 90% profesional). ✅

## 2. Masalah

1. Akses ke tenaga profesional kesehatan mental terbatas, terutama di luar kota besar.
2. Calon klien sulit menilai kredensial profesional.
3. Stigma membuat orang enggan mencari bantuan dengan identitas terbuka.
4. Profesional independen kesulitan mengelola jadwal, pembayaran, dan pencairan.

## 3. Tujuan & metrik keberhasilan

| Tujuan ✅ | Metrik 💡 (target ditetapkan PO ❓) |
|---|---|
| Mempermudah akses layanan | Waktu dari install → booking pertama; % pengguna yang booking ≤ 7 hari |
| Profesional terverifikasi | 100% profesional aktif berstatus Approved dengan dokumen berlaku |
| Booking & pembayaran mudah | Conversion booking → paid; payment success rate |
| Pendapatan profesional | Akurasi ledger 100% (rekonsiliasi harian tanpa selisih) |
| Ekosistem berkelanjutan | Repeat booking rate, retensi profesional 90 hari, NPS |
| Keselamatan pengguna | Waktu respons insiden krisis; 100% insiden ditinjau manusia |

## 4. Ruang lingkup

### 4.1 Dalam lingkup produk penuh ✅
Seluruh fitur di master prompt bagian 6–11.

### 4.2 Lingkup MVP (rilis pertama) ✅ DISEPAKATI 22 Des 2026
Disetujui pemilik produk pada 22 Des 2026 (lihat [decision log](../00-decisions/decision-log.md#dl-001)). Tabel di bawah kini mengikat; perubahan lingkup harus lewat keputusan baru.
Prinsip: luncurkan **sempit dan aman** di satu negara, lalu perluas.

| Area | MVP | Ditunda |
|---|---|---|
| Negara | Indonesia saja (arsitektur tetap multi-negara) | Negara lain sampai kajian hukum selesai |
| Usia | 18+ saja | Pengguna di bawah umur + guardian (butuh kajian hukum & alur safeguarding yang disahkan klinis) |
| Profesional | Psikolog & konselor | **Psikiater** — kemungkinan termasuk telemedisin di bawah PP 28/2024 yang mensyaratkan fasyankes; perlu struktur hukum (mis. kemitraan klinik) ⚖️ |
| Konsultasi | Chat + video terjadwal; voice | Instant consultation (butuh pool profesional on-duty yang cukup) |
| Pembayaran | Bayar per sesi via gateway berizin (VA, QRIS, e-wallet, kartu) | Wallet/top-up uang riil; subscription; paket kredit (setelah kajian hukum) |
| Payout | Pengajuan manual, disetujui finance, transfer via disbursement API atau manual | Payout otomatis terjadwal |
| Konten | Artikel edukasi (editorial) | Video, forum komunitas, progress tracking, rekomendasi |
| Krisis | Informasi darurat per negara, tombol bantuan, pelaporan insiden, review manusia | Eskalasi ke profesional on-duty 24/7 (hanya jika benar-benar tersedia) |

Alasan forum ditunda: master prompt mewajibkan moderasi aktif; tanpa tim moderator yang terlatih, forum adalah risiko keselamatan terbesar (penularan konten self-harm). 💡

## 5. Persona

| Persona | Deskripsi | Kebutuhan utama |
|---|---|---|
| Rina, 24, karyawan | Cemas akibat pekerjaan, belum pernah konseling | Privasi, harga jelas, profesional yang ramah, jadwal malam |
| Budi, 35, ayah | Mencari konselor untuk masalah keluarga | Spesialisasi tepat, verifikasi kredensial |
| Dimas, 17 (fase lanjut) | Remaja, butuh dukungan | Persetujuan wali, kerahasiaan sesuai hukum, safeguarding |
| Ibu Sari (guardian, fase lanjut) | Orang tua Dimas | Kontrol persetujuan & pembayaran tanpa membaca isi sesi |
| Dr. Maya, psikolog klinis | Praktik mandiri | Verifikasi cepat, jadwal fleksibel, pencairan andal |
| Andi, konselor | Konselor karier/relasi | Profil menarik, pendapatan transparan |
| Staf internal | Admin, finance, verifikator, moderator, support | Alat kerja sesuai role, akses minimum |

## 6. Kebutuhan fungsional (ringkas)

Rincian per fitur di [feature-breakdown.md](feature-breakdown.md). ID requirement dipakai untuk pelacakan uji.

### Klien
- **FR-AUTH**: register (email/telepon), verifikasi email & telepon (OTP), login, logout, lupa password, social login (Google, Apple — Apple wajib jika ada social login lain di iOS 💡 cek ulang guideline 4.8), manajemen sesi & perangkat, verifikasi usia, manajemen persetujuan. ✅
- **FR-PROFILE**: data profil, display name/pseudonym untuk konsultasi, bahasa, zona waktu, negara; emergency contact opsional. Tidak menjanjikan anonimitas absolut. ✅
- **FR-DISCOVERY**: pencarian & filter (kategori, spesialisasi, pengalaman, bahasa, negara/yurisdiksi, harga, ketersediaan, rating, metode, verified), sorting, favorit, rekomendasi (fase lanjut). ✅
- **FR-BOOKING**: scheduled & instant; pencegahan double booking, bentrok, booking tanpa pembayaran valid, booking ke profesional non-aktif atau di luar yurisdiksi/kewenangan. ✅
- **FR-CONSULT**: chat, voice, video dengan room, status, waktu, durasi, referensi booking & pembayaran, status koneksi, riwayat. Rekaman nonaktif default. ✅
- **FR-CHAT**: real-time, status kirim/baca, lampiran terbatas & dipindai, notifikasi, riwayat, lapor, blokir. ✅
- **FR-HISTORY**, **FR-REVIEW** (hanya dari sesi selesai & terbayar), **FR-NOTIF** (tanpa isi sensitif di push), **FR-CONTENT**, **FR-COMMUNITY**, **FR-PROGRESS**, **FR-SUBSCRIPTION**. ✅
- **FR-SAFETY**: tombol bantuan darurat selalu terjangkau, kontak darurat per negara, pelaporan insiden. ✅

### Profesional
- **FR-PRO-REG**, **FR-PRO-VERIFY** (Pending → Under Review → Approved/Rejected; Suspended; Expired; pengingat kedaluwarsa), **FR-PRO-DASH**, **FR-PRO-SCHEDULE**, **FR-PRO-SESSION** (accept/reject dengan alasan, start/end, catatan klinis privat, ringkasan untuk klien, lapor insiden), **FR-PRO-EARNINGS**, **FR-PRO-WITHDRAW**. ✅

### Internal (Filament)
- **FR-ADM-***: overview, user mgmt, professional mgmt, transaksi, withdrawal, konten, moderasi, konfigurasi sistem, analitik & ekspor CSV/Excel sesuai permission. ✅
- Admin umum **tidak** dapat mengakses pesan konsultasi atau catatan klinis; akses khusus hanya via break-glass. ✅

## 7. Kebutuhan non-fungsional

| ID | Kebutuhan | Target 💡 |
|---|---|---|
| NFR-SEC | Security by design | OWASP ASVS L2 untuk seluruh API; kontrol L3 untuk modul clinical & finance; OWASP MASVS L2 untuk mobile |
| NFR-PRIV | Privacy by design | Data minimization, enkripsi field untuk data spesifik, retensi terdokumentasi |
| NFR-AVAIL | Ketersediaan | 99,5% bulanan untuk MVP; 99,9% setelah skala |
| NFR-PERF | Performa API | p95 < 300 ms untuk endpoint baca; p95 < 800 ms untuk endpoint transaksi |
| NFR-RT | Real-time | Latensi pesan chat p95 < 1 s dalam region |
| NFR-SCALE | Skala awal | 50.000 pengguna terdaftar, 2.000 sesi/hari, 300 sesi video bersamaan (🔶 asumsi untuk sizing) |
| NFR-A11Y | Aksesibilitas | WCAG 2.2 AA; dukungan screen reader, dynamic type, kontras |
| NFR-I18N | Lokalisasi | id & en saat rilis; penambahan bahasa tanpa ubah kode (ARB/JSON + tabel terjemahan konten) |
| NFR-OBS | Observability | Log terpusat tanpa data sensitif, metrics, tracing, alert |
| NFR-DR | Pemulihan | RPO ≤ 15 menit, RTO ≤ 4 jam (MVP) |
| NFR-MAINT | Maintainability | Modular monolith, test coverage ≥ 80% untuk modul finance/booking/authorization |
| NFR-OFFLINE | Offline | Status offline yang jelas; cache baca (profil, riwayat); antrean kirim pesan dengan retry |

## 8. Di luar lingkup (eksplisit)
- Diagnosis atau triase oleh AI. AI tidak boleh menjadi satu-satunya deteksi krisis. ✅
- Resep obat elektronik (sampai struktur hukum psikiater jelas). 🔶
- Perekaman sesi audio/video. ✅ (default off; tidak dibangun di MVP)
- Layanan uang elektronik mandiri. ✅

## 9. Asumsi 🔶
1. Entitas hukum operator berbadan hukum Indonesia (PT) dan akan mendaftar sebagai PSE lingkup privat.
2. Profesional adalah mitra independen, bukan karyawan.
3. Harga konsultasi ditetapkan profesional dalam rentang min–maks yang diatur admin per negara & kategori.
4. Pembayaran ditangkap sebelum sesi; dana profesional berstatus *pending* hingga sesi selesai + masa sengketa, lalu *available*.
5. Satu aplikasi Flutter dengan dua *flavor* (klien & profesional) — lihat ADR-002.

## 10. Keputusan terbuka
Lihat [open-decisions.md](../00-decisions/open-decisions.md). D-01 dan D-02 sudah diputuskan (22 Des 2026). Yang paling memblokir sekarang: D-04 struktur hukum platform, D-05 penanggung biaya gateway, D-06 pajak, D-08 penanggung jawab klinis, D-10 hosting, D-13 gateway.
