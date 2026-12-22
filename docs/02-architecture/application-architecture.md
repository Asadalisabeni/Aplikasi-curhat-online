# Application Architecture

## 1. Gambaran sistem

```mermaid
flowchart LR
  subgraph Mobile[Flutter app]
    CA[Flavor Klien]
    PA[Flavor Profesional]
  end
  subgraph Edge
    CDN[CDN + WAF]
  end
  subgraph Backend[Laravel modular monolith]
    API[REST API /api/v1]
    WS[Reverb WebSocket]
    ADM[Filament admin /admin]
    Q[Queue workers - Horizon]
    SCH[Scheduler]
  end
  PG[(PostgreSQL)]
  RD[(Redis)]
  S3[(Object storage S3)]
  RTC[Layanan WebRTC terkelola]
  PGW[Payment gateway]
  PUSH[FCM / APNs]
  MAIL[Email / SMS / WA OTP]

  CA & PA --> CDN --> API
  CA & PA <--> WS
  CA & PA <--> RTC
  ADM --> PG
  API --> PG & RD & S3
  Q --> PG & RD & PUSH & MAIL & PGW
  PGW -- webhook bertanda tangan --> API
  API -- token room --> RTC
  RTC -- webhook event --> API
```

## 2. Gaya arsitektur: Modular Monolith ✅

Satu aplikasi Laravel yang di-deploy sebagai beberapa *process type* (web, worker, scheduler, websocket), dipecah menjadi modul dengan batas tegas. Alasan: tim kecil–menengah, transaksi lintas modul butuh konsistensi ACID (booking + pembayaran + ledger), biaya operasional rendah. Modul dirancang agar dapat diekstrak menjadi layanan terpisah nanti (mis. Ledger, Consultation). 💡

### Modul & tanggung jawab

| Modul | Tanggung jawab | Data milik modul |
|---|---|---|
| `Identity` | auth, token, perangkat, OTP, MFA, RBAC | users, roles, permissions, devices, refresh_tokens |
| `Profile` | profil klien, preferensi, guardian | user_profiles, guardian_relationships |
| `Consent` | persetujuan & versinya | policy_documents, user_consents |
| `Region` | negara, yurisdiksi, mata uang, bahasa, emergency resources | countries, jurisdictions, emergency_resources |
| `Professional` | registrasi, kredensial, verifikasi, profil publik | professional_* |
| `Scheduling` | availability, exceptions, slot | availability_rules, availability_exceptions |
| `Booking` | appointment, hold, reschedule, cancel | appointments, appointment_status_history |
| `Consultation` | session, room, chat, connection events | consultation_sessions, conversations, messages |
| `Clinical` | catatan klinis, ringkasan, progress | clinical_notes, consultation_summaries (skema `clinical`) |
| `Payment` | order, payment intent, gateway adapter, webhook, refund, chargeback | orders, payment_transactions, refunds, chargebacks |
| `Ledger` | double-entry, saldo turunan | ledger_accounts, ledger_journals, ledger_entries (skema `finance`) |
| `Payout` | withdrawal, payout | payout_accounts, withdrawal_requests, payout_transactions |
| `Safety` | insiden, eskalasi, break-glass | emergency_incidents, break_glass_grants (skema `safety`) |
| `Content` | artikel, video, kategori, editorial | content_* |
| `Community` | forum, komentar, reaksi | community_* |
| `Moderation` | laporan, tindakan | moderation_reports, moderation_actions |
| `Review` | rating & review | reviews |
| `Notification` | template, kanal, preferensi, outbox | notification_templates, notifications |
| `Subscription` | paket & langganan (G) | subscription_plans, subscriptions, service_credits |
| `Audit` | audit log append-only | audit_logs (skema `audit`) |
| `Admin` | resource Filament per modul | — |

### Aturan antar-modul 💡
1. Modul hanya memanggil modul lain melalui **kelas kontrak publik** (`Modules\X\Contracts\*`) atau **domain event**; tidak query tabel modul lain secara langsung.
2. Efek samping lintas modul (notifikasi, ledger posting setelah pembayaran) lewat **event + transactional outbox** agar tidak hilang saat crash.
3. Aturan ini ditegakkan dengan test arsitektur (Pest `arch()`), dijalankan di CI.

## 3. Alur kritikal

### 3.1 Booking + pembayaran (mencegah double booking & double charge)

```mermaid
sequenceDiagram
  participant C as Klien
  participant API
  participant DB as PostgreSQL
  participant G as Gateway
  C->>API: POST /appointments (slot, Idempotency-Key)
  API->>DB: INSERT appointment status=held, hold_expires=+10m (exclusion constraint cegah overlap)
  API-->>C: 201 appointment held
  C->>API: POST /appointments/{id}/checkout (Idempotency-Key)
  API->>DB: buat order + snapshot harga/komisi/pajak
  API->>G: create charge (external_id=order_id)
  G-->>API: payment instructions
  API-->>C: instruksi bayar
  G->>API: webhook paid (signature)
  API->>API: verifikasi signature + ambil ulang status dari gateway
  API->>DB: TX: payment=succeeded, appointment=confirmed, posting ledger, outbox event
  API-->>G: 200
  Note over API,DB: Hold kedaluwarsa tanpa bayar -> scheduler set expired & lepas slot
```

Jika webhook tiba setelah hold kedaluwarsa dan slot sudah diambil orang lain → otomatis refund penuh + notifikasi. 💡

### 3.2 Sesi konsultasi
1. T−10 menit: tombol "Masuk" aktif. API memeriksa: peserta adalah klien/profesional appointment tersebut, appointment `confirmed`, waktu dalam jendela.
2. API membuat/menemukan room dan menerbitkan **token room berumur pendek** per peserta.
3. Event join/leave/reconnect dicatat dari webhook penyedia RTC → `session_connection_events`.
4. Sesi berakhir: profesional menekan End, atau waktu habis + toleransi. Status → `completed` memicu settlement `pending → held`.

### 3.3 Withdrawal
Profesional mengajukan → sistem mengunci nominal (journal `available → reserved`) → finance review → approve → payout (manual/disbursement API) → callback sukses → journal `reserved → paid` → status Completed. Penolakan membalik reserved → available.

## 4. Arsitektur Flutter

### Lapisan (clean architecture proporsional) 💡
```
presentation (widget, page, controller/notifier)
   ↓
application (use case hanya bila logikanya nyata; tidak wajib untuk CRUD sederhana)
   ↓
domain (entity, value object, repository interface)
   ↓
data (repository impl, API client, DTO, cache lokal)
```

| Aspek | Pilihan 💡 | Alasan |
|---|---|---|
| State management | Riverpod | Teruji, testable, tidak bergantung BuildContext |
| Routing | go_router dengan guard berbasis role & status auth | Deep link, redirect |
| HTTP | Dio + interceptor (auth refresh, idempotency key, retry terbatas) | Kontrol penuh |
| Model | freezed + json_serializable | Immutable, aman |
| Penyimpanan aman | flutter_secure_storage (Keychain/Keystore) untuk token | Bukan SharedPreferences |
| Cache lokal | Drift (SQLite) terenkripsi untuk data non-klinis; isi chat **tidak** disimpan permanen di perangkat secara default ❓ | Mengurangi risiko perangkat hilang |
| i18n | `flutter_localizations` + ARB (id, en) | Standar resmi |
| Realtime | client Pusher-protocol untuk Reverb | Kompatibel |
| A/V | SDK resmi penyedia WebRTC terpilih | — |

> Versi paket tidak dikunci di dokumen ini; dicek kompatibilitasnya dengan Flutter 3.50 saat Phase 3.

### Satu codebase, dua flavor (ADR-002) 💡
Workspace (Dart pub workspaces / melos) berisi `apps/client`, `apps/professional`, dan paket bersama `packages/core`, `packages/design_system`, `packages/api_client`, `packages/consultation`. Dapat dirilis sebagai **dua aplikasi store** atau satu (❓ D-03). Rekomendasi: dua aplikasi — memisahkan izin, ukuran app, dan pengalaman; profesional tidak tercampur sebagai klien.

### State wajib per layar ✅
Setiap layar data mengimplementasikan `loading`, `empty`, `error (dengan retry)`, `offline`, `content` melalui satu widget `AsyncStateView` bersama — tidak ada duplikasi.

## 5. Admin (Filament)
- Panel terpisah per kelompok: `/admin` (operasional), `/finance` (finance), `/clinical` (clinical safety & break-glass) 💡 — memudahkan pembatasan akses dan audit.
- Policy Laravel per resource; Filament hanya UI di atas policy yang sama dengan API.
- Tidak ada aksi *delete* pada resource finansial; hanya *reversal/adjustment*.
- Akses admin via jaringan terbatas (VPN/Zero Trust) + MFA. 💡
