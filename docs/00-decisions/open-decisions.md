# Keputusan Terbuka untuk Pemilik Produk

Urut berdasarkan seberapa memblokir. Kolom "Rekomendasi" adalah usulan tim, bukan keputusan.

| ID | Keputusan | Opsi | Rekomendasi 💡 | Memblokir fase | Butuh |
|---|---|---|---|---|---|
| ~~D-01~~ | Negara & batas usia MVP | **✅ DIPUTUSKAN 22 Des 2026: Indonesia saja, 18+** ([DL-001](decision-log.md#dl-001)) | — | — | — |
| ~~D-02~~ | Psikiater di MVP? | **✅ DIPUTUSKAN 22 Des 2026: ditunda dari MVP** ([DL-001](decision-log.md#dl-001)) | — | — | — |
| ~~D-03~~ | Satu app atau dua app di store | **✅ DIPUTUSKAN 22 Des 2026: dua app, satu codebase** ([DL-002](decision-log.md#dl-002)) | — | — | — |
| D-04 | Struktur hukum platform (marketplace PSE vs penyelenggara telekesehatan vs kemitraan fasyankes) | — | Tunggu opini hukum | 4 | Hukum |
| ~~D-05~~ | Siapa menanggung fee gateway | **✅ DIPUTUSKAN 22 Des 2026: hibrida — platform untuk QRIS/VA (dan metode murah lain), klien untuk kartu & internasional** ([DL-002](decision-log.md#dl-002)) | — | — | — |
| D-06 | Perlakuan pajak (PPN, PPh) | — | Konsultan pajak | 6 | Pajak |
| ~~D-07~~ | Kebijakan refund & pembatalan | **✅ DIPUTUSKAN SEMENTARA 23 Des 2026: usulan §7, sebagai setting** ([DL-005](decision-log.md#dl-005)) | — | — | Pengesahan PO + Clinical Lead |
| D-08 | Siapa Clinical Lead berlisensi | — | Rekrut sebelum Phase 5 | 5 | PO |
| ~~D-09~~ | Vendor voice/video | **✅ DIPUTUSKAN 22 Des 2026: LiveKit di balik adapter; PoC jaringan tetap sebelum produksi** ([DL-004](decision-log.md#dl-004)) | — | — | — |
| ~~D-10~~ | Cloud & region hosting | **✅ DIPUTUSKAN 22 Des 2026: hyperscaler region Jakarta** → **AWS ap-southeast-3** ([DL-002](decision-log.md#dl-002), [DL-003](decision-log.md#dl-003)) | — | — | — |
| D-11 | Nasib booking yang sudah ada saat lisensi profesional Expired | batalkan+refund / izinkan sampai tanggal X | Batalkan + refund + bantu pindah profesional | 4 | Klinis, PO |
| D-12 | Masa retensi tiap kelas data | — | Lihat ERD §6 | 3 | Hukum, klinis |
| ~~D-13~~ | Payment gateway Indonesia pertama | **✅ DIPUTUSKAN 23 Des 2026: Xendit (sandbox), di balik adapter** ([DL-005](decision-log.md#dl-005)) | — | — | Penawaran tertulis sebelum produksi |
| D-14 | Nama merchant di mutasi bank (privasi) | nama brand / nama PT netral | Nama PT netral | 6 | PO |
| D-15 | Nama & logo brand | 5 alternatif | Pilih 1–2 untuk uji pengguna + cek merek | 2 | PO |
| ~~D-16~~ | Masa sengketa sebelum dana profesional `available` | **✅ DIPUTUSKAN 22 Des 2026: 3 hari** (dapat dikonfigurasi admin) ([DL-002](decision-log.md#dl-002)) | — | — | — |
| ~~D-17~~ | Minimum & fee withdrawal | **✅ DIPUTUSKAN 23 Des 2026: Rp100.000, 1× gratis per 7 hari** ([DL-005](decision-log.md#dl-005)) | Biaya penarikan tambahan belum diputuskan | — | Finance |
| D-18 | Komisi berbeda per negara/kategori? | — | Infrastruktur siap; default 10% | 6 | PO |
| ~~D-19~~ | Penyimpanan isi chat di perangkat | **✅ DIPUTUSKAN 22 Des 2026: tidak disimpan di perangkat** ([DL-004](decision-log.md#dl-004)) | — | — | — |
| D-20 | Auto-accept booking atau profesional harus menerima manual | — | Pilihan per profesional, default auto-accept untuk slot yang dibuka | 4 | PO |
| D-21 | Siapa menanggung fee **e-wallet** (GoPay, OVO, DANA, ShopeePay) | platform / klien | Putuskan setelah penawaran gateway (D-13); bila fee ≤ ±1,5% → platform | 6 | PO, finance |
| D-22 | Parameter pemesanan: minimum notice, horizon, durasi sesi, lama hold, batas hold per klien | — | 120 menit; 60 hari; 30/45/60/90 menit; 10 menit; 3 hold ([phase-4-status](../06-delivery/phase-4-status.md)) | 4 | PO, Clinical Lead |
| D-23 | Batas harga sesi per negara | — | ID: Rp50.000–Rp5.000.000 | 4 | PO, Finance |
| D-24 | Daftar spesialisasi awal | — | 12 usulan di `ProfessionalReferenceSeeder` | 4 | Clinical Lead |
