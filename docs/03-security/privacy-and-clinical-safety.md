# Privacy & Clinical Safety Requirements

> ⚖️ Dokumen ini adalah kebutuhan produk/teknis, **bukan** opini hukum atau pedoman klinis. Prosedur klinis harus disusun dan disahkan oleh penanggung jawab klinis berlisensi (master prompt §10.1). Fitur keselamatan tidak boleh dirilis sebelum prosedur tersebut disahkan.

## A. PRIVASI

### A1. Klasifikasi data
| Kelas | Contoh | Perlakuan |
|---|---|---|
| P0 — Klinis | Catatan klinis, ringkasan, progress, isi pesan konsultasi, insiden | Data pribadi spesifik (UU PDP: data kesehatan termasuk kesehatan mental). Skema terpisah, enkripsi field, akses peserta saja, break-glass |
| P1 — Identitas & keuangan | KTP/paspor, dokumen kredensial, rekening, DOB | Bucket/skema terpisah, enkripsi field, akses role khusus |
| P2 — Pribadi umum | Nama, email, telepon, foto | Akses pemilik + support terbatas |
| P3 — Operasional | Status booking, metrik agregat | Akses internal sesuai role |
| P4 — Publik | Profil publik profesional, artikel | Publik |

Catatan: **fakta bahwa seseorang memakai layanan kesehatan mental** sudah merupakan data sensitif — berlaku untuk notifikasi, email subject, deskripsi tagihan di mutasi bank/e-wallet (gunakan nama merchant netral ❓ D-14), dan analitik pihak ketiga.

### A2. Prinsip & kebutuhan
| ID | Kebutuhan |
|---|---|
| PRV-01 | Persetujuan eksplisit & terpisah untuk: syarat layanan, kebijakan privasi, pemrosesan data kesehatan, komunikasi pemasaran (opt-in), analitik non-esensial. Disimpan dengan versi dokumen, waktu, perangkat. |
| PRV-02 | Data minimization: hanya kumpulkan yang diperlukan per tujuan; DOB untuk verifikasi usia, bukan untuk ditampilkan. |
| PRV-03 | Purpose limitation: data klinis tidak dipakai untuk pemasaran, rekomendasi iklan, atau pelatihan model AI tanpa dasar hukum & persetujuan terpisah. |
| PRV-04 | Hak subjek data: akses, koreksi, ekspor (format mesin-baca), penarikan persetujuan, penghapusan — melalui app dan dicatat sebagai tiket dengan SLA. |
| PRV-05 | Penghapusan: akun dinonaktifkan → masa tenggang → anonimisasi data pribadi; data yang wajib disimpan (keuangan, catatan klinis sesuai aturan) dipertahankan dengan akses dibatasi, lalu dihapus saat retensi habis. Pengguna diberi penjelasan apa yang tidak bisa dihapus dan alasannya. |
| PRV-06 | SDK pihak ketiga: tidak ada SDK iklan; analitik produk *self-hosted* atau dengan DPA dan tanpa event yang memuat data klinis/identitas sesi. |
| PRV-07 | Pejabat Pelindungan Data Pribadi (DPO) ditunjuk ⚖️ (cek dampak putusan MK 2025 atas Pasal 53). |
| PRV-08 | DPIA (penilaian dampak pelindungan data) sebelum go-live dan setiap fitur baru yang memproses data P0. |
| PRV-09 | Transfer data lintas negara (mis. vendor RTC/email di luar negeri) dinilai terhadap ketentuan UU PDP ⚖️; DPA dengan setiap pemroses. |
| PRV-10 | Breach response runbook dengan jangka waktu notifikasi sesuai hukum tiap negara. |
| PRV-11 | Kebijakan privasi per negara & per bahasa, versi tersimpan, perubahan material memicu persetujuan ulang. |

### A3. Anonimitas yang jujur ✅
Copy UI yang diusulkan: *"Profesional hanya melihat nama tampilan yang Anda pilih. Kami tetap menyimpan identitas asli Anda secara terbatas untuk keamanan, pembayaran, dan kewajiban hukum. Dalam kondisi tertentu — misalnya ada risiko serius terhadap keselamatan Anda atau orang lain — kerahasiaan dapat dibatasi sesuai hukum dan kode etik profesi."* (final oleh tim hukum & klinis)

### A4. Pengguna di bawah umur (G — bukan MVP)
Tidak mengasumsikan satu batas usia global ✅. Konfigurasi per negara: `min_age_self_consent`, `min_age_with_guardian`, `guardian_required_for_payment`, `confidentiality_rules`. UU PDP mensyaratkan persetujuan orang tua/wali untuk pemrosesan data anak ⚖️. Sebelum diaktifkan: verifikasi relasi wali, kebijakan privasi khusus anak, alur safeguarding (termasuk kewajiban pelaporan kekerasan), pembatasan fitur (mis. forum), pelatihan profesional untuk layanan remaja.

## B. KESELAMATAN KLINIS

### B1. Tata kelola ✅
| Peran | Tanggung jawab |
|---|---|
| Clinical Lead (psikolog klinis/psikiater berlisensi) ❓ D-08 | Menyusun & mengesahkan pedoman konsultasi, batas klinis, prosedur krisis, safeguarding, kode etik, eskalasi |
| Clinical Safety Officer (rotasi) | Meninjau insiden, memegang break-glass klinis |
| Clinical Advisory Board (fase lanjut) | Review berkala, audit kualitas |

Setiap prosedur disimpan sebagai dokumen berversi (`policy_documents` tipe `clinical_protocol`), dengan tanggal pengesahan & penanggung jawab.

### B2. Batas layanan (scope of service) ✅
- Ditampilkan saat onboarding, sebelum booking pertama, dan di halaman bantuan: layanan **tidak menggantikan** layanan medis atau gawat darurat.
- Kewenangan per kategori dikonfigurasi per negara (contoh: diagnosis & resep hanya psikiater/dokter sesuai regulasi). Sistem mencegah fitur di luar kewenangan (mis. konselor tidak memiliki modul resep).

### B3. Kebutuhan fitur krisis
| ID | Kebutuhan |
|---|---|
| SAF-01 | Tombol **Bantuan Darurat** tersedia di setiap layar utama dan di ruang konsultasi; maksimal 2 ketukan menuju kontak darurat. |
| SAF-02 | Kontak darurat per negara dari tabel `emergency_resources` (nama, nomor, jam operasi, bahasa, `verified_at`, `verified_by`). **Tidak di-hard-code.** Setiap entri wajib diverifikasi ulang minimal tiap 6 bulan; entri kedaluwarsa memicu alert. |
| SAF-03 | Halaman bantuan dapat dibuka **tanpa login dan offline** (di-cache di app). |
| SAF-04 | Profesional dapat menandai risiko dalam sesi dan membuat incident record terstruktur (jenis, tingkat, tindakan yang diambil). |
| SAF-05 | Klien dapat melaporkan penyalahgunaan/perilaku profesional; laporan dengan indikasi bahaya langsung masuk antrean Clinical Safety. |
| SAF-06 | Indikator kata kunci/klasifikasi otomatis (P1) hanya **menandai untuk review manusia** dan dapat menampilkan informasi bantuan; tidak mengambil keputusan klinis, tidak menghubungi pihak ketiga otomatis. ✅ Tidak mengandalkan AI sebagai satu-satunya sistem. |
| SAF-07 | Eskalasi ke profesional on-duty **hanya ditampilkan** bila jadwal on-duty terisi pada saat itu (dicek real-time). Jika tidak, app mengarahkan ke layanan darurat setempat. ✅ |
| SAF-08 | SLA review insiden ditetapkan Clinical Lead (usul: kritis ≤ 1 jam pada jam operasional, dengan cakupan jam yang jujur ditampilkan). |
| SAF-09 | Sesi yang dihentikan karena krisis tidak dikenai penalti/biaya tambahan bagi klien. |
| SAF-10 | Data insiden di skema `safety`, akses terbatas, retensi sesuai kebijakan. |
| SAF-11 | Profesional dapat mengakhiri/menolak sesi dengan klien yang melakukan pelecehan; klien dapat memblokir profesional. |
| SAF-12 | Kebijakan konten forum: larangan konten metode self-harm, moderasi sebelum/setelah publikasi, sumber bantuan otomatis pada topik sensitif. |
| SAF-13 | Uji acceptance #16: setiap alur di atas diuji terhadap prosedur yang telah disahkan; tanpa pengesahan → fitur tidak dirilis. |

### B4. Catatan klinis vs ringkasan ✅
- `clinical_notes`: privat profesional penulis; berversi; tidak terlihat klien, admin, atau profesional lain.
- `consultation_summaries`: ditulis terpisah oleh profesional, dibagikan eksplisit (tombol "Bagikan ke klien"), dapat diedit sebelum dibagikan.
- Kontinuitas antar-profesional (klien pindah profesional): hanya dengan persetujuan eksplisit klien ❓.

### B5. Perekaman ✅
Tidak ada perekaman audio/video di MVP. Jika kelak dibutuhkan (mis. supervisi), butuh dasar hukum, persetujuan kedua pihak per sesi, indikator visual, dan retensi terbatas.
