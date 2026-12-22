# ADR-0001: Modular monolith Laravel + skema PostgreSQL terpisah untuk data sensitif

- Status: Diusulkan · 22 Des 2026
- Konteks: Master prompt menetapkan Laravel modular monolith & PostgreSQL. Data klinis dan finansial butuh isolasi akses lebih ketat; transaksi booking–pembayaran–ledger butuh konsistensi ACID.
- Keputusan: Satu aplikasi Laravel, modul dengan kontrak publik dan test arsitektur; satu cluster PostgreSQL dengan skema `clinical`, `consult`, `finance`, `identity_docs`, `safety`, `audit` dan role DB terpisah; enkripsi field untuk data P0/P1.
- Konsekuensi: (+) konsistensi transaksi, biaya rendah, tim kecil produktif. (−) disiplin batas modul harus ditegakkan CI; koneksi DB per role menambah konfigurasi. Bisa diekstrak ke layanan/DB terpisah bila skala atau regulasi menuntut.
