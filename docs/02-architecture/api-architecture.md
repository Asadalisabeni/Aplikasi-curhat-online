# API Architecture

## 1. Konvensi ✅/💡
| Aspek | Keputusan |
|---|---|
| Gaya | REST, JSON, resource-oriented |
| Versi | Prefix path `/api/v1`; breaking change → `/v2`; header `Sunset` untuk deprecation |
| Dokumentasi | OpenAPI 3.1 digenerate dari kode; diff OpenAPI dicek di CI untuk breaking change |
| Auth | Bearer access token (TTL 15 menit) + refresh token berotasi (TTL 30 hari, sekali pakai, deteksi reuse → cabut seluruh family) |
| Error | RFC 9457 `application/problem+json` dengan `type`, `title`, `status`, `detail`, `errors` (validasi per field), `request_id` |
| Pagination | Cursor (`?cursor=…&limit=…`), maksimum limit 100 |
| Filter/sort | `?filter[category]=psychologist&sort=-rating` |
| Idempotensi | Header `Idempotency-Key` **wajib** untuk POST yang membuat order, payment, refund, withdrawal, appointment |
| Locale | `Accept-Language` (id, en); konten dikembalikan sesuai locale + fallback |
| Waktu | ISO 8601 UTC; klien mengonversi ke zona lokal |
| Uang | `{ "amount_minor": 10000000, "currency": "IDR", "formatted": "Rp100.000" }` |
| Rate limit | Per user + per IP; endpoint sensitif (login, OTP, reset) jauh lebih ketat; header `RateLimit-*` |
| Validasi | FormRequest Laravel untuk setiap endpoint; tidak ada endpoint tanpa validasi ✅ |
| Otorisasi | Policy per resource; default deny; test otorisasi untuk setiap endpoint |

## 2. Peta endpoint (v1, ringkas)

### Auth & akun
```
POST   /auth/register                 POST /auth/otp/send | /auth/otp/verify
POST   /auth/login                    POST /auth/refresh
POST   /auth/logout                   POST /auth/password/forgot | /reset
POST   /auth/social/{provider}
GET    /me                            PATCH /me/profile
GET    /me/devices                    DELETE /me/devices/{id}
GET    /me/consents                   POST /me/consents
POST   /me/data-export                POST /me/deletion-request
```
### Regional & konfigurasi publik
```
GET /config/bootstrap        (negara aktif, fitur aktif, versi minimum app)
GET /countries/{code}/emergency-resources
GET /policies/{type}?country=ID&locale=id
```
### Discovery
```
GET /professionals?filter[...]&sort=...
GET /professionals/{id}
GET /professionals/{id}/availability?from=&to=&method=
POST|DELETE /me/favorites/{professionalId}
GET /categories  GET /specializations
```
### Booking
```
POST  /appointments                     (hold slot)            [Idempotency-Key]
POST  /appointments/{id}/checkout       (buat order + payment) [Idempotency-Key]
GET   /appointments?status=upcoming|completed|cancelled
GET   /appointments/{id}
POST  /appointments/{id}/cancel
POST  /appointments/{id}/reschedule
POST  /instant-requests                 (P1)
```
### Konsultasi
```
POST /appointments/{id}/session/join    → token room RTC + channel WebSocket
POST /sessions/{id}/end                 (profesional)
GET  /conversations/{id}/messages?cursor=
POST /conversations/{id}/messages       [Idempotency-Key = client message id]
POST /conversations/{id}/attachments    (presigned upload, dipindai sebelum tersedia)
POST /messages/{id}/report  POST /users/{id}/block
```
### Pembayaran
```
GET  /orders/{id}                       GET /payment-methods?country=ID
POST /orders/{id}/refund-requests
POST /webhooks/payments/{gateway}       (tanpa auth user; verifikasi signature + IP allowlist bila tersedia)
POST /webhooks/rtc/{provider}
```
### Profesional (`/pro/...`, butuh role professional)
```
POST  /pro/application                 PATCH /pro/application/steps/{step}
POST  /pro/credentials                 (presigned upload ke bucket identity_docs)
GET   /pro/verification
GET|PUT /pro/offerings  GET|PUT /pro/availability/rules  POST /pro/availability/exceptions
PATCH /pro/status                      (accepting_bookings, instant_enabled)
GET   /pro/appointments                POST /pro/appointments/{id}/accept | /reject
GET|POST /pro/sessions/{id}/clinical-notes
PUT   /pro/sessions/{id}/summary       POST /pro/sessions/{id}/summary/share
POST  /pro/incidents
GET   /pro/earnings/summary            GET /pro/earnings/transactions
GET|POST /pro/payout-accounts          POST /pro/withdrawals [Idempotency-Key]   GET /pro/withdrawals
GET   /pro/dashboard
```
### Konten, review, notifikasi
```
GET /content?type=article&category=   GET /content/{slug}
POST|DELETE /me/bookmarks/{contentId}
POST /appointments/{id}/review
GET  /notifications   POST /notifications/read
POST /me/device-tokens
POST /safety/help-events               (catat bahwa klien membuka bantuan; tanpa isi)
```
Admin tidak memakai REST publik; Filament mengakses domain melalui service/policy yang sama.

## 3. Realtime (Reverb)
- Channel privat: `private-conversation.{id}`, `private-user.{id}`.
- Otorisasi channel via `/broadcasting/auth` memakai policy yang sama dengan REST.
- Event: `message.created`, `message.read`, `session.status`, `appointment.updated`. Payload event **tidak** berisi isi pesan bila notifikasi dikirim lewat push; isi pesan hanya lewat channel terenkripsi TLS ke peserta yang berhak.

## 4. Kontrak webhook masuk
1. Terima → verifikasi signature (HMAC/token sesuai gateway) → tolak bila gagal (401, tanpa detail).
2. Simpan raw event (unique `gateway+event_id`) → 200 cepat.
3. Worker memproses: **ambil ulang status dari API gateway** (tidak mempercayai payload saja), transisi state machine, posting ledger.
4. Replay aman (idempoten).

## 5. Versi aplikasi mobile
`/config/bootstrap` mengembalikan `min_supported_version` per platform → app menampilkan layar wajib update bila di bawah minimum (untuk patch keamanan).

## 6. Contoh error
```json
{
  "type": "https://api.example.com/problems/slot-unavailable",
  "title": "Jadwal tidak tersedia",
  "status": 409,
  "detail": "Slot ini baru saja dipesan. Silakan pilih waktu lain.",
  "request_id": "01JF…"
}
```
