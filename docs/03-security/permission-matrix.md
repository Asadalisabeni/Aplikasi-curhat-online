# Matriks Permission (teruji otomatis)

Sumber kebenaran: `RolesAndPermissionsSeeder::GRANTS` dan policy tiap resource. Matriks ini **diuji otomatis** oleh
`backend/tests/Feature/Phase7/PermissionMatrixTest.php` (gerbang keluar Phase 7). Mengubah salah satu = mengubah keduanya; CI gagal bila tidak cocok.

## Permission per role (staf)

| Role | Permission |
|---|---|
| `admin` | `users.view`, `users.suspend`, `content.manage`, `settings.manage`, `bookings.view` |
| `customer_support` | `users.view`, `support.tickets`, `bookings.view` |
| `finance_admin` | `finance.view`, `withdrawals.approve`, `commission.propose`, `refunds.manage`, `settlements.record` |
| `verification_officer` | `professionals.verify` |
| `moderator` | `moderation.manage` |
| `clinical_safety_officer` | `incidents.review`, `safety.resources_manage`, `break_glass.request` |
| `super_admin` | `roles.manage`, `settings.manage`, `commission.approve`, `audit.view`, `break_glass.approve`, `users.view` |

`client`, `professional`, `guardian`, dan akun tanpa role **tidak bisa masuk** panel admin.

## Panel admin: siapa membuka apa

| Resource | Role yang boleh |
|---|---|
| Pengguna | admin, customer_support, super_admin |
| Verifikasi profesional | verification_officer |
| Janji temu (status & waktu, tanpa identitas klien) | admin, customer_support |
| Pembayaran, Refund, Pencairan, Settlement, Ledger | finance_admin |
| Aturan komisi | finance_admin (usul), super_admin (setujui, four-eyes) |
| Ulasan (moderasi) | moderator |
| Insiden keselamatan, Kontak darurat | clinical_safety_officer |
| Break-glass | clinical_safety_officer (ajukan, buka milik sendiri), super_admin (putuskan; tidak bisa membuka isi) |
| Pengaturan sistem, Feature flag, Template notifikasi | admin, super_admin (lihat aturan ubah di bawah) |
| Artikel (alur editorial) | admin (`content.manage`); persetujuan isi oleh profesional terverifikasi lewat aplikasi profesional |
| Audit log | super_admin |

**Lebih ketat dari matriks desain ([security-architecture §3](security-architecture.md)):** admin dan customer support tidak melihat transaksi sama sekali (desain: "◐ agregat/status"), dan super admin tidak melihat data keuangan. Bila perlu, tambahkan nanti dengan permission baru.

## Aturan yang ikut diuji
- Tidak ada role yang bisa menghapus (`delete`/`deleteAny`) atau mengedit langsung record di resource admin mana pun. Perubahan hanya lewat aksi khusus yang diaudit. **Pengecualian tercatat:** `clinical_safety_officer` mengedit kontak darurat (perubahan nama/nomor/jam membatalkan verifikasi); `admin` mengedit artikel yang masih draf atau dikembalikan peninjau (teks yang sudah ditinjau terkunci).
- Tidak ada resource admin untuk catatan klinis, ringkasan, atau pesan konsultasi. Satu-satunya jalan staf ke data itu adalah break-glass (DL-006).
- Setiap route API wajib token, kecuali daftar publik yang tercatat di test (auth, pembatalan hapus akun selama masa tenggang, direktori profesional publik, artikel terbit, kontak darurat, webhook bertanda tangan, dokumentasi API yang di luar `local` dikunci gate Scramble).
- Pengaturan: `safety.*` **terkunci** di panel (butuh pengesahan Clinical Lead, D-08); `refund.*`, `withdrawals.*`, `settlement.*`, `payment.*`, `break_glass.*`, `professional_category.*` hanya super admin; sisanya `settings.manage`. Setiap perubahan diaudit (nilai lama/baru + alasan).
- Template notifikasi: teks push tidak boleh memuat placeholder (layar kunci); kanal lain hanya boleh memakai placeholder yang sudah ada; perubahan wajib alasan dan diaudit.
