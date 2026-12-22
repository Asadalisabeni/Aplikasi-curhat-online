# Feature Breakdown Structure (FBS)

Prioritas: **P0** = MVP wajib · **P1** = segera setelah MVP · **P2** = fase lanjut · **G** = bergantung keputusan hukum/PO.
Setiap fitur dianggap selesai hanya jika memenuhi Definition of Done di master prompt bagian 17.

## 1. Platform & Identitas
| ID | Fitur | Prioritas |
|---|---|---|
| 1.1 | Registrasi email/telepon + OTP | P0 |
| 1.2 | Login, logout, lupa password | P0 |
| 1.3 | Social login Google & Apple | P1 |
| 1.4 | Token akses pendek + refresh token berotasi, deteksi reuse | P0 |
| 1.5 | Manajemen perangkat & sesi (lihat & cabut) | P0 |
| 1.6 | Verifikasi usia (deklarasi DOB + aturan per negara) | P0 |
| 1.7 | Verifikasi usia kuat / KYC (vendor eKYC) | G |
| 1.8 | Manajemen persetujuan & riwayat persetujuan | P0 |
| 1.9 | Akun guardian, relasi, persetujuan wali | G |
| 1.10 | RBAC 9 role + permission granular | P0 |
| 1.11 | MFA wajib untuk staf internal & profesional | P0 |
| 1.12 | Hak subjek data: akses, koreksi, ekspor, penghapusan | P0 |

## 2. Profil & Regionalisasi
| 2.1 | Profil klien + pseudonym konsultasi | P0 |
| 2.2 | Negara, bahasa, zona waktu, mata uang | P0 |
| 2.3 | Konfigurasi negara (layanan aktif, kebijakan, darurat, metode bayar) | P0 |
| 2.4 | Lokalisasi id/en; tambah bahasa tanpa ubah kode | P0 |

## 3. Profesional
| 3.1 | Registrasi multi-langkah + unggah dokumen | P0 |
| 3.2 | Alur verifikasi (6 status) + checklist per kategori & negara | P0 |
| 3.3 | Pengingat kedaluwarsa dokumen (90/30/7 hari) & auto-Expired | P0 |
| 3.4 | Profil publik (hanya klaim terverifikasi yang tampil) | P0 |
| 3.5 | Jadwal mingguan, pengecualian/libur, durasi sesi, buffer | P0 |
| 3.6 | Toggle ketersediaan instan | P1 |
| 3.7 | Dashboard statistik & pendapatan | P0 |
| 3.8 | Data payout (rekening) terverifikasi | P0 |
| 3.9 | Psikiater (alur khusus telemedisin) | G |

## 4. Discovery
| 4.1 | Pencarian teks + filter + sorting | P0 |
| 4.2 | Favorit | P1 |
| 4.3 | Rekomendasi berbasis preferensi (rule-based dulu) | P2 |
| 4.4 | Matching kuesioner singkat (non-diagnostik) | P2 |

## 5. Booking
| 5.1 | Scheduled booking dengan slot hold sementara (mis. 10 menit) | P0 |
| 5.2 | Pencegahan double booking (constraint DB) | P0 |
| 5.3 | Validasi yurisdiksi & kewenangan | P0 |
| 5.4 | Accept/reject oleh profesional (atau auto-accept, konfigurasi) | P0 |
| 5.5 | Reschedule & cancel sesuai kebijakan | P0 |
| 5.6 | Instant consultation (antrian & timeout) | P1 |
| 5.7 | Pengingat sesi (24 jam, 1 jam, 10 menit) | P0 |

## 6. Konsultasi
| 6.1 | Ruang chat konsultasi real-time | P0 |
| 6.2 | Video call | P0 |
| 6.3 | Voice call | P0 |
| 6.4 | Status sesi & log koneksi | P0 |
| 6.5 | Lampiran gambar/dokumen (tipe & ukuran dibatasi, malware scan) | P1 |
| 6.6 | Lapor & blokir | P0 |
| 6.7 | Catatan klinis privat profesional | P0 |
| 6.8 | Ringkasan sesi yang dibagikan ke klien | P1 |
| 6.9 | Progress tracking | P2 |
| 6.10 | Proteksi screenshot di layar konsultasi (Android FLAG_SECURE; iOS deteksi) | P1 |

## 7. Pembayaran & Keuangan
| 7.1 | Abstraksi payment gateway + 1 gateway Indonesia | P0 |
| 7.2 | VA, QRIS, e-wallet, kartu (sesuai gateway) | P0 |
| 7.3 | Webhook bertanda tangan + idempotensi | P0 |
| 7.4 | Ledger double-entry immutable | P0 |
| 7.5 | Engine komisi (bps, snapshot) | P0 |
| 7.6 | Refund (penuh/parsial) | P0 |
| 7.7 | Chargeback | P1 |
| 7.8 | Rekonsiliasi harian otomatis | P0 |
| 7.9 | Withdrawal manual + approval finance | P0 |
| 7.10 | Disbursement API | P1 |
| 7.11 | Paket konsultasi / service credit | G |
| 7.12 | Subscription | G |
| 7.13 | Wallet uang riil | G (hanya via mitra berizin) |
| 7.14 | Gateway internasional | P2 |

## 8. Keselamatan Klinis
| 8.1 | Halaman & tombol bantuan darurat (per negara) | P0 |
| 8.2 | Pelaporan insiden oleh profesional & klien | P0 |
| 8.3 | Workflow review insiden oleh manusia | P0 |
| 8.4 | Indikator kata kunci di chat sebagai *alat bantu* (bukan otomatisasi keputusan) | P1 |
| 8.5 | Eskalasi ke profesional on-duty | G (hanya jika tersedia) |
| 8.6 | Safeguarding anak | G |

## 9. Notifikasi
| 9.1 | Push FCM/APNs dengan teks generik | P0 |
| 9.2 | Email transaksional | P0 |
| 9.3 | SMS/WhatsApp OTP | P0 |
| 9.4 | Template notifikasi dikelola admin, multi-bahasa | P0 |
| 9.5 | Notifikasi in-app | P0 |

## 10. Konten & Komunitas
| 10.1 | Artikel + kategori + workflow editorial (draft → review profesional → publish) | P0 |
| 10.2 | Bookmark & riwayat baca | P1 |
| 10.3 | Video edukasi | P2 |
| 10.4 | Forum + moderasi | P2 |

## 11. Review
| 11.1 | Rating & review dari appointment selesai | P0 |
| 11.2 | Moderasi review | P0 |
| 11.3 | Laporan perilaku tidak profesional | P0 |

## 12. Admin (Filament)
| 12.1 | Overview dashboard | P0 |
| 12.2 | User mgmt (suspend, ban, laporan, aktivitas) | P0 |
| 12.3 | Antrean verifikasi profesional | P0 |
| 12.4 | Booking & transaksi | P0 |
| 12.5 | Withdrawal mgmt | P0 |
| 12.6 | Konten | P0 |
| 12.7 | Moderasi | P1 |
| 12.8 | Konfigurasi sistem & feature flags | P0 |
| 12.9 | Laporan & ekspor CSV/Excel | P1 |
| 12.10 | Break-glass access | P0 |
| 12.11 | Audit log viewer | P0 |
