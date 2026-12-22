# Risk Assessment

Skala: Kemungkinan (K) & Dampak (D) 1–5; Skor = K×D. ≥ 15 = kritis.

## 1. Regulasi & hukum ⚖️

| ID | Risiko | K | D | Skor | Mitigasi | Pemilik |
|---|---|---|---|---|---|---|
| R-L1 | Platform dikategorikan sebagai penyelenggara telemedisin/fasyankes digital yang wajib izin/registrasi Kemenkes (PP 28/2024; pernyataan Wamenkes Nov 2026 tentang regulasi seluruh platform kesehatan digital) | 4 | 5 | **20** | Opini hukum di Phase 1; opsi struktur: kemitraan dengan fasyankes berizin; pantau Permenkes turunan | PO + hukum |
| R-L2 | Layanan psikiater (dokter) mensyaratkan fasyankes & STR/SIP; resep obat | 4 | 5 | **20** | Tunda psikiater dari MVP atau melalui klinik mitra | PO |
| R-L3 | Verifikasi profesional tidak memadai (SILP/STR/lisensi konselor) | 3 | 5 | **15** | Checklist per kategori disahkan ahli; cek ke registri resmi bila ada; re-verifikasi berkala | Verif. Officer |
| R-L4 | Ketidakpatuhan UU PDP untuk data spesifik (kesehatan) | 3 | 5 | **15** | DPIA, DPO, enkripsi, persetujuan eksplisit, DPA vendor, runbook breach | DPO |
| R-L5 | Fitur wallet/paket dianggap uang elektronik tanpa izin | 3 | 5 | **15** | Tidak ada wallet di MVP; mitra berizin; opini hukum | Finance + hukum |
| R-L6 | Kewajiban lokalisasi data kesehatan | 3 | 4 | 12 | Hosting region Jakarta; vendor RTC dengan server regional/self-host | Arsitek |
| R-L7 | Perlakuan pajak marketplace salah | 3 | 4 | 12 | Konsultan pajak; TaxPolicy dapat dikonfigurasi | Finance |
| R-L8 | Ekspansi internasional tanpa kesiapan legal per negara | 2 | 5 | 10 | Feature flag per negara; checklist kesiapan negara | PO |
| R-L9 | Pengguna di bawah umur mendaftar dengan DOB palsu | 4 | 4 | **16** | Deklarasi usia + sinyal risiko; profesional dilatih menangani indikasi klien di bawah umur (SOP); verifikasi kuat saat fitur minor diaktifkan | Clinical + PO |

## 2. Keselamatan klinis

| ID | Risiko | K | D | Skor | Mitigasi |
|---|---|---|---|---|---|
| R-C1 | Klien dalam krisis tidak tertangani | 3 | 5 | **15** | Prosedur krisis disahkan; tombol bantuan offline; kontak darurat terverifikasi; review insiden manusia |
| R-C2 | Kontak darurat usang/salah | 3 | 5 | **15** | `verified_at` + reverifikasi 6 bulanan + alert |
| R-C3 | Menjanjikan eskalasi 24/7 yang tidak tersedia | 2 | 5 | 10 | SAF-07: tampil hanya bila on-duty tersedia |
| R-C4 | Pelanggaran etik oleh profesional (boundary, pelecehan) | 2 | 5 | 10 | Kode etik, pelaporan, suspend cepat, audit metadata sesi |
| R-C5 | Forum menjadi sumber konten berbahaya | 3 | 4 | 12 | Forum ditunda; moderasi aktif saat rilis |

## 3. Keamanan & privasi

| ID | Risiko | K | D | Skor | Mitigasi |
|---|---|---|---|---|---|
| R-S1 | Kebocoran pesan/catatan klinis | 2 | 5 | 10 | Enkripsi field, skema terpisah, IDOR test, pentest |
| R-S2 | Penyalahgunaan akses staf | 2 | 5 | 10 | Least privilege, break-glass, audit hash-chain, review akses |
| R-S3 | Pengambilalihan akun via SIM-swap/OTP | 3 | 4 | 12 | Rate limit, notifikasi login, MFA opsional untuk klien |
| R-S4 | Kerentanan dependensi | 3 | 3 | 9 | SCA, Renovate, patch policy |

## 4. Finansial

| ID | Risiko | K | D | Skor | Mitigasi |
|---|---|---|---|---|---|
| R-F1 | Double charge / double payout | 2 | 5 | 10 | Idempotensi, unique constraint, four-eyes, rekonsiliasi |
| R-F2 | Webhook palsu menandai lunas | 2 | 5 | 10 | Signature + re-fetch status |
| R-F3 | Margin negatif pada harga rendah (fee gateway vs 10%) | 4 | 3 | 12 | Keputusan D-05; harga minimum; routing metode termurah |
| R-F4 | Chargeback setelah payout | 2 | 3 | 6 | Masa sengketa sebelum `available`; cadangan risiko |
| R-F5 | Fraud profesional (akun palsu untuk cuci uang/klien fiktif) | 2 | 4 | 8 | KYC profesional, deteksi pola (klien=profesional sama perangkat), batas withdrawal |

## 5. Teknis & operasional

| ID | Risiko | K | D | Skor | Mitigasi |
|---|---|---|---|---|---|
| R-T1 | Kualitas video buruk di jaringan Indonesia | 3 | 4 | 12 | PoC vendor; fallback ke voice/chat dalam sesi yang sama |
| R-T2 | Lock-in vendor RTC / gateway | 3 | 3 | 9 | Abstraksi adapter |
| R-T3 | Ruang lingkup terlalu besar → terlambat | 4 | 4 | **16** | MVP sempit, gerbang fase, feature flag |
| R-T4 | Laravel 13 bug-fix berakhir Q3 2027 | 5 | 2 | 10 | Upgrade terjadwal ke Laravel 14 |
| R-T5 | Penolakan App Store/Play (kebijakan kesehatan) | 3 | 4 | 12 | Baca ulang guideline (Apple 1.4.1 dll.) sebelum submit; siapkan dokumen izin & disclaimer |
| R-T6 | Ketersediaan profesional tidak cukup (cold start) | 4 | 4 | **16** | Rekrut kohort awal sebelum peluncuran; instant consultation ditunda |

## 6. Ringkasan risiko kritis
R-L1, R-L2, R-L9, R-T3, R-T6, R-L3, R-L4, R-L5, R-C1, R-C2. **Dua yang dapat menggagalkan model bisnis**: R-L1 & R-L2 → opini hukum adalah pekerjaan pertama setelah dokumen ini disetujui.
