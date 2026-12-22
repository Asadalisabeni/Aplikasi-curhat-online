# Security Architecture

Standar acuan 💡: OWASP ASVS (L2 umum, L3 untuk clinical/finance), OWASP MASVS (mobile), OWASP API Security Top 10, CIS Benchmarks untuk infrastruktur. **Belum ada klaim kepatuhan** — kepatuhan dibuktikan lewat audit/pentest di Phase 9.

## 1. Threat model ringkas (STRIDE)

| Aset | Ancaman utama | Kontrol |
|---|---|---|
| Pesan & catatan klinis | Akses tidak sah oleh staf/peserta lain (IDOR), kebocoran DB | Policy per objek, skema & role DB terpisah, enkripsi field, break-glass |
| Akun pengguna | Credential stuffing, SIM-swap OTP | Rate limit, deteksi anomali, MFA opsional, notifikasi login baru |
| Akun staf | Phishing, penyalahgunaan hak | MFA wajib (WebAuthn untuk Super Admin/Finance), akses admin via VPN/ZTNA, least privilege, review akses kuartalan |
| Dana | Double payout, webhook palsu, manipulasi komisi | Signature + re-fetch status, idempotensi, four-eyes untuk payout besar & ubah komisi, ledger immutable |
| Dokumen identitas | Kebocoran, unduh massal | Bucket terpisah + KMS key terpisah, presigned URL berumur pendek, viewer watermark, log akses |
| Ketersediaan | DDoS, abuse API | CDN/WAF, rate limit, autoscaling |
| Rantai pasok | Dependency berbahaya | Lockfile, Renovate, `composer audit`, SCA, image scanning, signed images |

## 2. Autentikasi
- Password: Argon2id, kebijakan panjang ≥ 10 + cek terhadap daftar password bocor (k-anonymity), tanpa aturan komposisi aneh (NIST 800-63B). 💡
- OTP: 6 digit, TTL 5 menit, maksimum 5 percobaan, cooldown kirim ulang, terikat perangkat/sesi.
- Token: access 15 menit; refresh 30 hari, rotasi setiap pakai, disimpan hashed, family-id untuk deteksi reuse. Disimpan di Keychain/Keystore.
- Social login: verifikasi ID token di server (audience, issuer, nonce).
- MFA wajib: semua staf, profesional (TOTP/WebAuthn) 💡 — profesional mengakses data klinis.
- Sesi staf Filament: idle timeout 15 menit, absolute 8 jam.

## 3. Otorisasi (RBAC + kepemilikan objek)

Matriks ringkas (✔ penuh, ◐ terbatas, — tidak ada):

| Data / aksi | Client | Professional | Guardian | Support | Moderator | Verif. Officer | Finance | Admin | Super Admin |
|---|---|---|---|---|---|---|---|---|---|
| Profil sendiri | ✔ | ✔ | ✔ | ◐ lihat | — | — | — | ◐ | ◐ |
| Pesan konsultasi | ◐ milik sendiri | ◐ sesi miliknya | — | — | ◐ hanya pesan dilaporkan | — | — | — | break-glass |
| Catatan klinis | — | ◐ milik sendiri | — | — | — | — | — | — | break-glass (Clinical Safety Officer) |
| Ringkasan sesi | ◐ yang dibagikan | ✔ miliknya | ◐ ❓ | — | — | — | — | — | — |
| Dokumen kredensial | — | ◐ milik sendiri | — | — | — | ✔ | — | — | ◐ |
| Transaksi | ◐ milik sendiri | ◐ pendapatan sendiri | ◐ tagihan anak | ◐ status | — | — | ✔ | ◐ agregat | ◐ |
| Approve payout | — | — | — | — | — | — | ✔ (four-eyes > ambang) | — | — |
| Ubah komisi | — | — | — | — | — | — | ◐ usul | — | ✔ setujui |
| Role & permission | — | — | — | — | — | — | — | — | ✔ |

Aturan: default deny; setiap query data milik pengguna di-scope ke pemilik (global scope + policy); test otomatis "user A tidak bisa akses resource user B" untuk setiap endpoint. ✅

Role tambahan yang diusulkan: **Clinical Safety Officer** (profesional klinis berlisensi di staf) — satu-satunya pemegang break-glass klinis. 💡

## 4. Break-glass access ✅
1. Staf berwenang mengajukan: scope (mis. satu sesi), alasan wajib, kategori insiden.
2. Persetujuan orang kedua (kecuali kondisi darurat yang didefinisikan SOP; tetap ditinjau pasca-kejadian).
3. Grant berlaku terbatas (mis. 60 menit), read-only, hanya objek dalam scope.
4. Setiap akses tercatat di audit log; notifikasi ke DPO & Clinical Lead; laporan mingguan break-glass.
5. Pemberitahuan ke pengguna sesuai kebijakan & hukum ⚖️.

## 5. Kriptografi & data
- TLS 1.2+ (prefer 1.3) di semua jalur; HSTS; tidak ada endpoint HTTP.
- Enkripsi at rest: disk/DB managed (default) **+** enkripsi field aplikasi (envelope, KMS) untuk data sensitif — lihat ERD §1.
- Kunci terpisah per kelas data (clinical, messages, identity_docs, finance); rotasi tahunan; kripto-shredding untuk penghapusan.
- Backup terenkripsi, di akun/region terpisah, uji restore bulanan.

## 6. Mobile (MASVS)
- Token di secure storage; tidak ada data sensitif di log/crash report.
- Layar konsultasi & catatan: Android `FLAG_SECURE`; iOS sembunyikan konten saat app di background/app switcher.
- Isi notifikasi push generik ("Anda memiliki pesan baru") ✅.
- Certificate pinning: 💡 dipertimbangkan dengan mekanisme rotasi pin (risiko outage bila salah kelola).
- Deteksi root/jailbreak: peringatan, bukan blokir (aksesibilitas & inklusivitas) 💡.
- Obfuscation build release; App Attest / Play Integrity untuk endpoint sensitif (P1).

## 7. Unggahan file
Presigned upload ke bucket karantina → pemindaian malware → validasi MIME & ukuran → pindah ke bucket final → baru dapat diakses. Gambar di-strip metadata EXIF (lokasi).

## 8. Logging & audit
- Log aplikasi terstruktur (JSON) dengan `request_id`; **dilarang** mencatat isi pesan, catatan klinis, token, nomor rekening, OTP.
- Audit log untuk: login staf, perubahan role, setiap aksi finansial, perubahan konfigurasi, akses dokumen identitas, break-glass, moderasi, ekspor data.
- Audit log append-only + hash chain + ekspor ke storage WORM.

## 9. Keamanan operasional
- Secret di secret manager; rotasi; tidak ada secret di repo (gitleaks di CI & pre-commit).
- SAST (Larastan level max, Psalm security / Semgrep), DAST (ZAP) di staging, SCA, container scan.
- Pentest pihak ketiga sebelum go-live dan tahunan.
- Incident response plan + **breach notification**: UU PDP mewajibkan pemberitahuan kegagalan pelindungan data dalam jangka waktu tertentu (sering dikutip 3×24 jam) ⚖️ — runbook disiapkan di Phase 9.
- Vulnerability disclosure policy (security.txt).
