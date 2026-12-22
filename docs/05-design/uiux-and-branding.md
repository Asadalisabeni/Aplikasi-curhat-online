# UI/UX Development Plan & Brand Exploration

## 1. Prinsip desain ✅
Modern, minimalis, premium, profesional, ramah, menenangkan, terpercaya. Target **WCAG 2.2 AA**.

Prinsip tambahan untuk konteks kesehatan mental 💡:
1. **Rendah beban kognitif** — satu tujuan utama per layar; booking ≤ 4 langkah.
2. **Tidak mendesak** — tanpa hitung mundur agresif, tanpa dark pattern, tanpa notifikasi pemasaran default.
3. **Bahasa hangat & tidak menghakimi** — panduan tone of voice; hindari istilah diagnostik di UI klien.
4. **Bantuan selalu terlihat, tidak menakutkan** — tombol bantuan konsisten di posisi yang sama.
5. **Privasi terasa** — penjelasan singkat "kenapa kami meminta ini" di setiap input sensitif.

## 2. Rencana kerja UI/UX (Phase 2, ± 6–8 minggu)
| Minggu | Output |
|---|---|
| 1 | Riset: 8–12 wawancara calon klien & 5–8 profesional (dengan persetujuan); audit kompetitor (pola, bukan menyalin) |
| 1–2 | Brand exploration (5 alternatif di §5) → pemilik produk memilih 1–2 untuk diuji |
| 2–3 | Information architecture, user flow semua role, wireframe low-fi |
| 3–4 | Design system v1: token, komponen, pola state (loading/empty/error/offline) |
| 4–6 | High-fidelity UI seluruh layar wajib (daftar §6) dalam id & en, mode terang & gelap |
| 6–7 | Prototype klik + uji usabilitas 5–8 peserta per role; uji aksesibilitas (kontras, screen reader, teks besar) |
| 8 | Revisi, handoff (Figma + token JSON → Flutter `ThemeExtension`) |

Validasi alur utama sebelum implementasi penuh ✅: onboarding, booking+bayar, masuk sesi, bantuan darurat, registrasi profesional, withdrawal.

## 3. Design system

### Token (contoh nama kerja "Teduh"; palet final mengikuti brand terpilih)
| Token | Nilai | Kontras (dihitung 22 Des 2026, rumus WCAG) |
|---|---|---|
| `color.primary` | #2F6F6A (teal tenang) | 5,83:1 vs putih ✓ AA teks normal |
| `color.surface` | #F7F5F0 (krem hangat) | — |
| `color.onSurface` | #1F2A2E | 13,49:1 vs surface ✓ |
| `color.onSurfaceMuted` | #5B6B70 | 5,10:1 vs surface ✓ |
| `color.primary` di atas surface | — | 5,35:1 ✓ |
| `color.accent` | #A8562F (terakota) | 5,20:1 vs putih ✓ |
| `color.danger` | #A23B3B | 6,51:1 vs putih ✓ |
| `color.primaryContainer` | #9FC9C1 dengan teks #1F2A2E | 8,12:1 ✓ |

Catatan: #C8754A (terakota terang) hanya 3,44:1 vs putih → **hanya** untuk elemen non-teks/dekoratif atau teks ≥ 24px.

- **Tipografi** 💡: font sans humanis dengan dukungan Latin Extended (untuk ekspansi), lisensi OFL — kandidat: *Plus Jakarta Sans* (heading, karya desainer Indonesia) + *Inter* (body). Skala M3 dengan dukungan text scaling hingga 200% tanpa terpotong.
- **Spasi**: grid 4pt (4, 8, 12, 16, 24, 32, 48).
- **Radius**: 12 (kartu), 20 (sheet), pill untuk chip.
- **Motion**: halus, ≤ 250ms, hormati "reduce motion".
- **Target sentuh**: ≥ 48×48 dp (melebihi minimum WCAG 2.2 2.5.8 sebesar 24×24 CSS px).

### Komponen inti (reusable, satu sumber) ✅
`AppButton`, `AppTextField` (dengan helper privasi), `AsyncStateView` (loading/empty/error/offline), `ProfessionalCard`, `VerifiedBadge`, `PriceBreakdown`, `SlotPicker` (sadar zona waktu), `PaymentMethodTile`, `SessionTimer`, `ChatBubble` (status kirim/baca), `EmergencyHelpButton`, `ConsentCheckbox`, `RatingInput`, `EarningsSummary`, `StatusTimeline` (verifikasi/withdrawal), `AppBottomSheet`, `AppDialog`.

### Aksesibilitas — checklist per layar
Label semantik semua kontrol; urutan fokus logis; tidak mengandalkan warna saja (badge verified = ikon + teks); kontras ≥ 4,5:1 (teks) dan ≥ 3:1 (komponen UI); dukungan teks besar & RTL-ready (untuk bahasa masa depan); caption/transkrip untuk video edukasi; alternatif chat bagi pengguna yang tidak bisa voice/video.

## 4. Lokalisasi
- String UI di ARB (`app_id.arb`, `app_en.arb`); bahasa baru = tambah file ARB + aktifkan di `countries/languages` config.
- Konten (artikel, kebijakan, template notifikasi, emergency resources) disimpan dengan tabel terjemahan di backend.
- Format tanggal, angka, mata uang via `intl` sesuai locale.

## 5. Brand exploration (5 alternatif) — ❓ belum dikunci ✅

> Semua nama wajib dicek ketersediaan merek (PDKI/DJKI Indonesia, WIPO Global Brand Database), domain, handle media sosial, dan nama di App Store/Play Store sebelum dipilih. **Pengecekan ini belum dilakukan.**

| # | Nama | Makna | Positioning | Konsep logo | Palet | Tipografi | Kepribadian |
|---|---|---|---|---|---|---|---|
| 1 | **Teduh** | "Teduh" = tempat berlindung yang sejuk, tenang | Ruang aman yang hangat untuk bercerita; kuat di Indonesia | Daun/kanopi lengkung yang membentuk ruang di bawahnya | Teal #2F6F6A, krem #F7F5F0, terakota #A8562F | Plus Jakarta Sans + Inter | Hangat, melindungi, membumi |
| 2 | **Lega** | Perasaan lega setelah beban terangkat | Fokus pada hasil emosional; singkat, mudah diingat | Garis napas (gelombang) yang melebar ke kanan | Biru langit tua #2B4C7E, biru muda, putih | Manrope + Inter | Optimis, ringan, jujur |
| 3 | **Selaras** | Harmoni antara pikiran, perasaan, hidup | Pendekatan holistik & profesional | Dua lingkaran yang saling mengisi (klien–profesional) | Sage #4E7D5B, pasir, arang | Fraunces (heading, serif lembut) + Inter | Seimbang, bijak, tenang |
| 4 | **Nara** | Netral lintas bahasa; bunyi lembut ("narasi" — setiap orang punya cerita) | Global-first, mudah diucapkan di banyak bahasa | Tanda kutip yang membentuk huruf "n" — cerita Anda didengar | Ungu lembut #7A5C99, lavender, putih | DM Sans | Empatik, modern, inklusif |
| 5 | **Ruang Pulih** (global: **Pulih**) | Ruang untuk pulih | Menekankan perjalanan pemulihan & kontinuitas | Pintu terbuka dengan cahaya | Cokelat hangat #8A5A44, krem, hijau zaitun | Lora + Source Sans 3 | Suportif, sabar, dapat dipercaya |

Catatan risiko 💡: nama berbahasa Indonesia (Teduh, Lega, Selaras, Pulih) kuat di pasar awal tetapi perlu sub-tagline untuk ekspansi; "Nara" paling netral global tetapi kemungkinan besar sudah dipakai banyak merek — cek merek prioritas tinggi. Kata "Pulih" juga dipakai oleh lembaga yang sudah ada di Indonesia — risiko kebingungan merek, cek sebelum dipertimbangkan.

## 6. Daftar layar wajib ✅
**Klien (22):** Splash, Onboarding, Registration, Login, Home, Search, Professional detail, Booking, Payment, Wallet (disembunyikan via feature flag sampai G), Consultation room, Chat, Video call, Voice call, History, Profile, Settings (termasuk privasi & perangkat), Subscription (flag), Educational content, Community (flag), Rating & review, Emergency support.
**Profesional (11):** Onboarding, Verification, Dashboard, Schedule, Booking management, Consultation room, Chat, Earnings, Withdrawal, Reports, Profile management.
**Admin (12, Filament):** Login, Overview, User mgmt, Professional verification, Booking mgmt, Payment mgmt, Financial mgmt, Withdrawal mgmt, Content mgmt, Moderation, Reports, System configuration.
