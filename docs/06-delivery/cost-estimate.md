# Estimated Infrastructure & Operational Costs

> 🔶 **Semua angka adalah estimasi kasar berbasis rentang, bukan penawaran vendor.** Harga cloud, RTC, SMS/WA, dan gateway belum diverifikasi dari halaman harga resmi atau penawaran tertulis. Angka dalam USD karena sebagian besar layanan cloud ditagih dalam USD; kurs asumsi **Rp16.000/USD** — perbarui saat penganggaran. Harus divalidasi ulang di akhir Phase 1 dengan kalkulator resmi dan penawaran.

## 1. Asumsi beban
| | MVP / beta | Pertumbuhan (tahun 1 akhir) |
|---|---|---|
| Pengguna terdaftar | 5.000 | 50.000 |
| Sesi per bulan | 1.500 | 20.000 |
| Rasio metode (chat/voice/video) | 40/20/40 | 40/20/40 |
| Durasi rata-rata | 50 menit | 50 menit |
| Menit peserta video+voice/bulan | 1.500 × 60% × 50 × 2 = 90.000 | 1.200.000 |

## 2. Infrastruktur bulanan (rentang)
| Komponen | MVP (USD/bln) | Pertumbuhan (USD/bln) | Catatan |
|---|---|---|---|
| Container compute (web, worker, reverb, admin) | 150–400 | 600–1.500 | Region Jakarta cenderung lebih mahal dari Singapura |
| PostgreSQL managed (HA, PITR) | 150–400 | 500–1.200 | Multi-AZ wajib untuk produksi |
| Redis managed (2 instance) | 60–150 | 200–500 | |
| Object storage + CDN + WAF | 30–100 | 150–400 | |
| Backup lintas region & WORM audit | 20–60 | 80–200 | |
| Observability (log, metrik, error tracking) | 50–200 | 300–800 | Volume log adalah penggerak biaya utama |
| Secret manager, KMS, DNS | 20–50 | 50–150 | |
| Staging environment | 100–250 | 200–500 | Ukuran lebih kecil |
| **Subtotal infra** | **≈ 600–1.600** | **≈ 2.100–5.250** | |

## 3. Layanan pihak ketiga berbasis pemakaian
| Layanan | Basis | MVP (USD/bln) | Pertumbuhan (USD/bln) |
|---|---|---|---|
| Voice/video WebRTC | per menit peserta (asumsi rentang USD 0,001–0,004/menit audio-video campuran; **verifikasi**) | 90–360 | 1.200–4.800 |
| OTP SMS/WhatsApp | per pesan | 50–200 | 300–1.200 |
| Email transaksional | per ribuan email | 10–30 | 30–100 |
| Push (FCM) | gratis | 0 | 0 |
| Malware scan unggahan | per file / instance | 0–50 | 50–200 |
| eKYC (bila diaktifkan) | per verifikasi | — | ❓ |

## 4. Biaya transaksi pembayaran
Dipotong per transaksi, bukan biaya tetap. Ilustrasi (lihat [sources](../research/sources.md), keyakinan rendah–sedang): VA ± Rp4.000, QRIS ± 0,7%, e-wallet & kartu umumnya 1,5–3%. Pada 20.000 sesi × rata-rata Rp150.000 → GMV Rp3 miliar/bln; fee gateway ± Rp60–90 juta/bln (≈ 2–3% GMV) — ditanggung sesuai D-05.

## 5. Biaya tetap tahunan / satu kali
| Item | Biaya | Keyakinan |
|---|---|---|
| Apple Developer Program | USD 99/tahun (per akun organisasi) | Tinggi (harga lama yang umum; cek ulang) |
| Google Play Console | USD 25 sekali | Tinggi (cek ulang) |
| Domain + TLS | Rendah (TLS via ACME/managed gratis) | Tinggi |
| Pentest pihak ketiga | USD 8.000–25.000 per putaran | Rendah |
| Opini hukum (telemedisin, PDP, pembayaran, pajak) | ❓ minta penawaran firma hukum | — |
| Lisensi font | 0 bila OFL | Tinggi |
| Desain/riset pengguna (insentif peserta) | kecil | — |

## 6. Biaya operasional non-infra (bulanan, ringkas)
| Item | Catatan |
|---|---|
| Tim pengembangan | Biaya terbesar; tergantung model (in-house/vendor) ❓ |
| Clinical Lead & Clinical Safety Officer | Wajib sebelum go-live |
| Verification officer, support, moderator | Mulai paruh waktu; skala dengan volume |
| DPO | Bisa merangkap/outsourced ⚖️ |
| Asuransi (cyber, professional liability) | ❓ dievaluasi |

## 7. Biaya per sesi (ilustrasi pertumbuhan)
Infra + pihak ketiga ≈ USD 3.600–11.000 / 20.000 sesi ≈ **USD 0,18–0,55 (≈ Rp2.900–8.800) per sesi**. Bandingkan dengan komisi rata-rata Rp15.000 per sesi (10% × Rp150.000) dikurangi fee gateway. Kesimpulan: infrastruktur bukan biaya dominan; biaya tim, klinis, support, dan akuisisi pengguna yang menentukan profitabilitas.

## 8. Cara menekan biaya 💡
- Container terkelola tanpa Kubernetes di awal.
- Chat via Reverb (tidak per-pesan berbayar).
- Self-host SFU (LiveKit) bila volume menit tinggi — trade-off biaya operasi.
- Log sampling & retensi pendek; tidak ada log payload.
- Reserved/committed-use discount setelah beban stabil (≥ 6 bulan).
