# Sumber Riset & Tanggal Verifikasi

**Tanggal verifikasi seluruh entri:** 22 Desember 2026, melalui pencarian web.

**Batasan jujur:** riset tahap ini adalah pencarian awal. Sebagian hasil berasal dari sumber sekunder (blog, media hukum, agregator). Kolom "Keyakinan" menunjukkan seberapa kuat dasar klaimnya. Semua klaim regulasi wajib dikonfirmasi penasihat hukum Indonesia (dan tiap negara ekspansi) sebelum dijadikan dasar keputusan. Tidak ada klaim kepatuhan hukum dalam dokumen ini.

## Teknologi

| Topik | Temuan | Sumber | Keyakinan |
|---|---|---|---|
| Laravel | Laravel 13 rilis 17 Mar 2026; PHP 8.3–8.5; bug fix s.d. Q3 2027, security fix s.d. Q1 2028. Laravel 12: bug fix berakhir Agu 2026, security s.d. Feb 2027. Tidak ada LTS; tiap major 18 bln bug fix + 2 thn security. Laravel 14 diperkirakan Q1 2027 (PHP ≥ 8.4). | [laravel.com/docs/13.x/releases](https://laravel.com/docs/13.x/releases) | Tinggi (situs resmi). Versi patch terbaru perlu dicek saat `composer create-project`. |
| Filament | Filament 5 (Jan 2026), butuh PHP 8.2+, Laravel 11.28+, Livewire 4; mendukung Laravel 13. Versi major sebelumnya mendapat bug fix 1 tahun setelah major baru. | [filamentphp.com version support policy](https://filamentphp.com/docs/5.x/introduction/version-support-policy), [upgrade guide](https://filamentphp.com/docs/5.x/upgrade-guide.md) | Tinggi untuk requirement; versi patch perlu dicek di Packagist. |
| Flutter | Rilis stabil terbaru 3.50 (11 Nov 2026) dengan Dart 3.14; patch 3.50.1 (20 Nov 2026). Jadwal 4 rilis stabil per tahun. | [docs.flutter.dev/release/whats-new](https://docs.flutter.dev/release/whats-new) | Sedang–tinggi. Detail fitur 3.50/Dart 3.14 belum diverifikasi. |

## Regulasi Indonesia (pasar awal) — ⚖️ semuanya PERLU VERIFIKASI HUKUM

| Topik | Temuan awal | Sumber | Keyakinan |
|---|---|---|---|
| Pelindungan data | UU 27/2022 (PDP) menggolongkan data kesehatan (termasuk kesehatan mental) sebagai **data pribadi spesifik**. Masa penyesuaian 2 tahun (berakhir Okt 2024). Status pembentukan Lembaga PDP dan aturan turunan khusus data kesehatan belum terkonfirmasi. Putusan MK (30 Jul 2025) mengubah Pasal 53(1)(b) terkait kewajiban pejabat PDP — isi lengkap belum dibaca. | [JDIH Komdigi](https://jdih.komdigi.go.id/produk_hukum/view/id/832/t/undangundang%2Bnomor%2B27%2Btahun%2B2022), [Hukumonline](https://www.hukumonline.com/berita/a/implikasi-uu-pdp-terhadap-data-pasien-lt634fd7122856c), [pasal.id](https://pasal.id/akn/id/act/uu/2022/27) | Tinggi untuk klasifikasi data; rendah untuk status kelembagaan. |
| Layanan psikologi | UU 23/2022 tentang Pendidikan dan Layanan Psikologi: STR diterbitkan induk organisasi profesi; **SILP** (Surat Izin Layanan Psikologi) memberi kewenangan layanan. Psikolog di fasyankes mengikuti aturan bidang kesehatan (Pasal 22). Status aturan turunan belum terkonfirmasi. | [peraturan.bpk.go.id UU 23/2022](https://peraturan.bpk.go.id/Details/218816/uu-no-23-tahun-2022) | Sedang. |
| Telemedisin | PP 28/2024 (pelaksana UU 17/2023 Kesehatan) mengatur telekesehatan/telemedisin; fasyankes dapat bekerja sama dengan PSE terdaftar; SDM wajib STR & SIP; ketentuan teknis didelegasikan ke Permenkes (status final belum terkonfirmasi). Nov 2026: Wamenkes menyatakan Kemenkes akan meregulasi seluruh platform kesehatan digital. | [Salinan PP 28/2024](https://kesmas.kemkes.go.id/assets/uploads/contents/others/Salinan_PP_Nomor_28_Tahun_2024.pdf), [Kemenkes](https://www.kemkes.go.id/id/peraturan-turunan-uu-kesehatan-atur-soal-penyelenggaraan-kesehatan-melalui-telekesehatan-dan-telemedisin), [Kemenkes – platform digital](https://www.kemkes.go.id/id/wamenkes-dante-seluruh-platform-kesehatan-digital-harus-diregulasi) | Sedang. **Risiko tinggi** — lihat risk assessment. |
| Sistem pembayaran | PBI 22/23/PBI/2020 (Sistem Pembayaran) berlaku 1 Jul 2021; PJP wajib izin BI (PBI 23/6/PBI/2021). Ketentuan uang elektronik (PBI 20/6/PBI/2018) — status keberlakuannya pasca reformasi belum terkonfirmasi. | [bi.go.id PBI 23/6/2021](https://www.bi.go.id/id/publikasi/peraturan/Pages/pbi_230621.aspx), [PBI 22/23/2020](https://www.bi.go.id/en/publikasi/peraturan/Documents/PBI_222320.pdf) | Sedang. Dasar keputusan "jangan bangun wallet uang riil sendiri". |

## Kebijakan app store

| Topik | Temuan | Sumber | Keyakinan |
|---|---|---|---|
| Apple 1.4.1 | Aplikasi medis yang dapat dipakai untuk diagnosis/terapi ditinjau lebih ketat; dapat diminta bukti izin regulator. Teks resmi terbaru dan ketentuan khusus telehealth belum dibaca langsung. | [App Review Guidelines](https://developer.apple.com/app-store/review/guidelines/) | Sedang. Wajib dibaca ulang sebelum submit. |
| Google Play | Belum diriset di tahap ini (kebijakan Health apps declaration, Data safety). | — | Belum diverifikasi. |

## Harga pihak ketiga

| Topik | Temuan | Sumber | Keyakinan |
|---|---|---|---|
| Payment gateway ID | Biaya VA umumnya ± Rp4.000/transaksi (+PPN menurut sebagian sumber); QRIS umum ± 0,7% MDR, dengan klaim aturan BI baru untuk transaksi kecil yang **belum terverifikasi dari sumber primer**. | [docs.midtrans.com/docs/pricing](https://docs.midtrans.com/docs/pricing), [help.xendit.co](https://help.xendit.co/hc/en-us/articles/360039086452-What-are-the-pricing-for-Xendit-products) | Rendah–sedang. Gunakan penawaran resmi tertulis dari vendor. |
| Video/chat SDK | Belum diriset harga. | — | Estimasi biaya memakai rentang, bukan harga vendor. |

## Yang belum diriset (dijadwalkan di Phase 1 lanjutan)

- Regulasi negara ekspansi (belum ada negara kedua yang ditetapkan).
- Kebijakan Google Play untuk aplikasi kesehatan.
- Aturan pajak (PPN atas komisi, PPh atas penghasilan profesional, kewajiban pemungutan marketplace).
- Kode etik HIMPSI & organisasi konselor terkait layanan daring.
- Nomor darurat & layanan krisis per negara (harus diverifikasi satu per satu oleh tim klinis).
