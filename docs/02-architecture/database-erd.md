# Database ERD & Desain Skema

PostgreSQL. Ini desain konseptual–logis; migration & seeder dibuat di Phase 3 dan dokumentasi final digenerate dari skema.

## 1. Prinsip
1. **Primary key**: `uuid` v7 (urut waktu, aman diekspos) untuk tabel yang terekspos API; `bigint identity` untuk tabel internal bervolume tinggi (ledger_entries, audit_logs, messages) dengan `public_id uuid` bila perlu diekspos. 💡
2. **Uang**: `bigint` minor unit + `char(3) currency`. Tidak ada float. ✅
3. **Waktu**: `timestamptz` UTC; zona waktu pengguna disimpan sebagai IANA string.
4. **Skema PostgreSQL terpisah** dengan role DB berbeda 💡:
   - `public` — data operasional umum.
   - `clinical` — clinical_notes, consultation_summaries, progress. Hanya role `app_clinical` yang bisa baca.
   - `consult` — conversations, messages, attachments.
   - `finance` — ledger, payment, payout. Role `app_finance`; tidak ada `UPDATE/DELETE` pada ledger.
   - `identity_docs` — metadata dokumen KYC/kredensial (file di bucket terpisah).
   - `safety` — emergency_incidents, break_glass_grants.
   - `audit` — audit_logs, append-only.
5. **Enkripsi field** (envelope encryption, kunci di KMS) untuk: isi pesan, catatan klinis, ringkasan, nomor rekening, nomor identitas, DOB, kontak darurat. Kolom yang perlu dicari memakai *blind index* (HMAC). 💡
6. **Soft delete** hanya untuk data operasional non-finansial (profil, konten, post). **Tidak** untuk ledger, payment, audit, consent (append-only). Penghapusan data pribadi = *anonimisasi/kripto-shredding* sesuai retensi, bukan hard delete berantai.
7. Riwayat status disimpan di tabel `*_status_history` untuk appointment, verifikasi, withdrawal, payment.

## 2. Evaluasi 40 tabel dari master prompt

| Tabel usulan | Keputusan | Alasan |
|---|---|---|
| users, roles, permissions | Pakai (spatie/laravel-permission: roles, permissions, model_has_roles, role_has_permissions) | Standar teruji |
| user_profiles | Pakai | Pisahkan kredensial dari data profil |
| guardian_relationships | Pakai (G) | |
| professional_profiles, professional_categories, specializations | Pakai + pivot `professional_specializations`, `professional_languages` | Normalisasi many-to-many |
| professional_credentials | Pakai | Satu baris per dokumen/lisensi, punya `expires_at` |
| professional_verifications | Pakai sebagai **kasus verifikasi** (satu per pengajuan/re-verifikasi) + status_history | |
| countries, jurisdictions | Pakai; tambah `currencies`, `languages`, `country_settings` | Regionalisasi |
| user_consents | Pakai + `policy_documents` (versi kebijakan) | Bukti persetujuan versi tertentu |
| appointments | Pakai | Pusat booking |
| availability_schedules | **Ganti** menjadi `availability_rules` (pola mingguan) + `availability_exceptions` | Slot dihitung, bukan disimpan per slot |
| consultation_sessions | Pakai (1 appointment → 1 session; reconnect dicatat di `session_connection_events`) | |
| conversations, messages | Pakai + `message_attachments`, `message_receipts` | |
| clinical_notes, consultation_summaries | Pakai, skema `clinical` | Pemisahan akses ✅ |
| educational_articles, content_categories | Generalisasi menjadi `content_items` (type: article/video) + `content_translations` | Hindari tabel paralel article/video |
| community_posts, community_comments | Pakai + `community_reactions`, `community_categories` | |
| moderation_reports | Pakai (polymorphic target) + `moderation_actions` | |
| subscriptions, subscription_plans | Pakai (G) + `service_credits` | |
| wallet_accounts, wallet_transactions | **Tidak dibuat sekarang** | Saldo profesional & klien direpresentasikan sebagai akun ledger. Wallet uang riil menunggu kajian hukum ✅ |
| financial_ledger_entries | Pecah menjadi `ledger_accounts`, `ledger_journals`, `ledger_entries` | Double-entry yang benar |
| payment_transactions | Pakai + `orders` (apa yang dibeli, snapshot harga) + `payment_webhook_events` | |
| refunds | Pakai + `chargebacks` | |
| platform_commissions | **Ganti** menjadi `commission_rules` (konfigurasi) | Nilai komisi per transaksi ada di snapshot order + ledger → tidak diduplikasi |
| withdrawal_requests, payout_transactions | Pakai + `payout_accounts` | |
| ratings, reviews | **Gabung** menjadi `reviews` (rating wajib, teks opsional) | Rating tanpa review tetap satu entitas |
| notifications | Pakai + `notification_templates`, `notification_preferences`, `device_tokens` | |
| emergency_incidents | Pakai, skema `safety` + `emergency_resources` | |
| audit_logs | Pakai, skema `audit` | |
| *(baru)* | `devices`, `refresh_tokens`, `otp_challenges`, `idempotency_keys`, `outbox_events`, `feature_flags`, `system_settings`, `break_glass_grants`, `blocks`, `favorites` | Kebutuhan dari NFR |

## 3. ERD per domain

### 3.1 Identitas, profil, regional
```mermaid
erDiagram
  users ||--|| user_profiles : has
  users ||--o{ devices : uses
  users ||--o{ refresh_tokens : holds
  users ||--o{ user_consents : gives
  policy_documents ||--o{ user_consents : "version of"
  users ||--o{ guardian_relationships : "guardian"
  users ||--o{ guardian_relationships : "minor"
  countries ||--o{ users : "resides"
  countries ||--o{ jurisdictions : contains
  countries ||--o{ emergency_resources : lists
  countries ||--|| country_settings : configures
  currencies ||--o{ countries : uses

  users {
      uuid id PK
      string email UK
      string phone_e164 UK
      timestamptz email_verified_at
      timestamptz phone_verified_at
      string status
      uuid country_id FK
      string locale
      string timezone
      timestamptz deleted_at
  }
  user_profiles {
      uuid user_id PK
      bytea legal_name_enc
      string display_name
      string pseudonym
      bytea dob_enc
      string age_band
      bytea emergency_contact_enc
  }
  user_consents {
      bigint id PK
      uuid user_id FK
      uuid policy_document_id FK
      string purpose
      bool granted
      inet ip
      timestamptz created_at
  }
  guardian_relationships {
      uuid id PK
      uuid guardian_user_id FK
      uuid minor_user_id FK
      string status
      string verification_method
      timestamptz verified_at
  }
```

### 3.2 Profesional & jadwal
```mermaid
erDiagram
  users ||--o| professional_profiles : "is"
  professional_categories ||--o{ professional_profiles : categorizes
  professional_profiles ||--o{ professional_credentials : owns
  professional_profiles ||--o{ professional_verifications : "reviewed in"
  professional_profiles }o--o{ specializations : "professional_specializations"
  professional_profiles }o--o{ jurisdictions : "professional_jurisdictions (licensed in)"
  professional_profiles ||--o{ service_offerings : offers
  professional_profiles ||--o{ availability_rules : sets
  professional_profiles ||--o{ availability_exceptions : sets

  professional_profiles {
      uuid id PK
      uuid user_id FK, UK
      uuid category_id FK
      string verification_status
      int years_experience
      text bio
      bool instant_enabled
      bool accepting_bookings
  }
  professional_credentials {
      uuid id PK
      uuid professional_id FK
      string type
      string number_enc
      string issuer
      date issued_at
      date expires_at
      string file_key
      string status
  }
  professional_verifications {
      uuid id PK
      uuid professional_id FK
      string status
      uuid reviewer_id FK
      text decision_reason
      timestamptz decided_at
  }
  service_offerings {
      uuid id PK
      uuid professional_id FK
      string method
      int duration_min
      bigint price_minor
      char currency
      bool active
  }
  availability_rules {
      uuid id PK
      uuid professional_id FK
      smallint weekday
      time start_local
      time end_local
      string timezone
  }
```

### 3.3 Booking & konsultasi
```mermaid
erDiagram
  appointments ||--o| consultation_sessions : "held as"
  appointments ||--o{ appointment_status_history : tracks
  appointments ||--|| orders : "paid by"
  consultation_sessions ||--o{ session_connection_events : logs
  appointments ||--|| conversations : "chat room"
  conversations ||--o{ messages : contains
  messages ||--o{ message_attachments : has
  consultation_sessions ||--o{ clinical_notes : "clinical schema"
  consultation_sessions ||--o| consultation_summaries : "shared with client"
  appointments ||--o| reviews : "may get"

  appointments {
      uuid id PK
      uuid client_id FK
      uuid professional_id FK
      uuid service_offering_id FK
      string type "scheduled|instant"
      string method
      tstzrange slot
      string status
      timestamptz hold_expires_at
      uuid jurisdiction_id FK
  }
  consultation_sessions {
      uuid id PK
      uuid appointment_id FK, UK
      string provider_room_id
      timestamptz started_at
      timestamptz ended_at
      int duration_sec
      string status
  }
  messages {
      bigint id PK
      uuid conversation_id FK
      uuid sender_id FK
      bytea body_enc
      string type
      timestamptz delivered_at
      timestamptz read_at
  }
  clinical_notes {
      uuid id PK
      uuid session_id FK
      uuid author_id FK
      bytea body_enc
      int version
  }
```

**Pencegahan double booking ✅** (dijamin database, bukan hanya aplikasi):
```sql
CREATE EXTENSION IF NOT EXISTS btree_gist;
ALTER TABLE appointments ADD CONSTRAINT no_overlap_per_professional
  EXCLUDE USING gist (professional_id WITH =, slot WITH &&)
  WHERE (status IN ('held','pending_payment','confirmed','in_progress'));
-- constraint serupa untuk client_id agar klien tidak punya dua sesi bersamaan
```

### 3.4 Keuangan
```mermaid
erDiagram
  orders ||--o{ payment_transactions : attempts
  payment_transactions ||--o{ payment_webhook_events : receives
  orders ||--o{ refunds : may
  payment_transactions ||--o{ chargebacks : may
  ledger_journals ||--|{ ledger_entries : "balanced lines"
  ledger_accounts ||--o{ ledger_entries : posts
  professional_profiles ||--o{ payout_accounts : has
  withdrawal_requests ||--o{ payout_transactions : executes
  commission_rules ||..o{ orders : "snapshot at checkout"

  orders {
      uuid id PK
      uuid appointment_id FK
      uuid client_id FK
      char currency
      bigint gross_minor
      bigint platform_fee_minor
      bigint professional_amount_minor
      bigint client_fee_minor
      bigint tax_minor
      int commission_bps
      jsonb pricing_snapshot
      string status
  }
  payment_transactions {
      uuid id PK
      uuid order_id FK
      string gateway
      string gateway_ref UK
      string method
      bigint amount_minor
      bigint gateway_fee_minor
      string status
      string idempotency_key UK
  }
  ledger_journals {
      bigint id PK
      uuid public_id UK
      string type
      string source_type
      uuid source_id
      uuid reverses_journal_id FK
      timestamptz posted_at
  }
  ledger_entries {
      bigint id PK
      bigint journal_id FK
      bigint account_id FK
      bigint debit_minor
      bigint credit_minor
      char currency
  }
  ledger_accounts {
      bigint id PK
      string code
      string owner_type
      uuid owner_id
      char currency
      string normal_side
  }
  withdrawal_requests {
      uuid id PK
      string reference UK
      uuid professional_id FK
      bigint amount_minor
      bigint fee_minor
      string status
      uuid payout_account_id FK
  }
```

Invarian ledger (ditegakkan trigger + test):
- Setiap journal: `SUM(debit) = SUM(credit)` per mata uang (constraint trigger *deferred*).
- `ledger_entries` & `ledger_journals`: trigger menolak `UPDATE`/`DELETE`; role aplikasi tidak memiliki privilege tersebut.
- Koreksi = journal baru dengan `reverses_journal_id`.

### 3.5 Keselamatan, moderasi, audit
```mermaid
erDiagram
  emergency_incidents }o--|| users : "about"
  emergency_incidents }o--o| consultation_sessions : "during"
  break_glass_grants }o--|| users : "granted to staff"
  moderation_reports ||--o{ moderation_actions : results
  audit_logs {
      bigint id PK
      uuid actor_id
      string actor_role
      string action
      string subject_type
      string subject_id
      jsonb changes_redacted
      inet ip
      string request_id
      timestamptz created_at
      bytea prev_hash
      bytea hash
  }
  emergency_incidents {
      uuid id PK
      uuid subject_user_id
      uuid reporter_id
      string severity
      string status
      bytea details_enc
      uuid assigned_to
      timestamptz resolved_at
  }
  break_glass_grants {
      uuid id PK
      uuid staff_id
      string scope
      string subject_id
      text reason
      uuid approved_by
      timestamptz expires_at
  }
```
`audit_logs` memakai *hash chain* (`hash = H(prev_hash || row)`) agar manipulasi terdeteksi; diekspor berkala ke storage WORM (object lock). 💡

## 4. Strategi indeks (awal)
| Tabel | Indeks |
|---|---|
| users | unique(lower(email)), unique(phone_e164) |
| professional_profiles | (verification_status, accepting_bookings), GIN trigram pada nama/bio untuk search |
| service_offerings | (professional_id, method, active), (currency, price_minor) |
| appointments | GiST exclusion (di atas), (client_id, slot), (status, hold_expires_at) untuk job kedaluwarsa |
| messages | (conversation_id, id DESC) |
| payment_transactions | unique(gateway, gateway_ref), unique(idempotency_key) |
| ledger_entries | (account_id, id) untuk saldo; materialized `account_balances` diperbarui via job/trigger |
| professional_credentials | (expires_at) WHERE status='valid' |
| audit_logs | (subject_type, subject_id, created_at), partisi bulanan |
| messages, audit_logs, ledger_entries | partisi berdasarkan waktu bila volume > puluhan juta baris |

## 5. Integritas transaksi
- Operasi finansial dalam satu transaksi DB dengan `SERIALIZABLE` atau `SELECT … FOR UPDATE` pada baris saldo yang relevan.
- Webhook: unique `(gateway, event_id)` di `payment_webhook_events` → pemrosesan idempoten.
- `idempotency_keys`: (key, user_id, endpoint, request_hash, response, expires_at).
- Outbox: event ditulis di transaksi yang sama, dikirim worker.

## 6. Retensi (usulan awal, ⚖️ ❓ D-12)
| Data | Usulan retensi | Catatan |
|---|---|---|
| Catatan klinis | Mengikuti ketentuan rekam medis/kode etik profesi yang berlaku | Wajib dikonfirmasi hukum & klinis |
| Pesan konsultasi | ❓ (usul: sama dengan catatan klinis, atau lebih pendek bila tidak dianggap rekam klinis) | |
| Ledger & transaksi | Minimal sesuai kewajiban dokumen pajak/perusahaan (sering 10 tahun di ID ⚖️) | |
| Dokumen identitas & kredensial | Selama akun aktif + periode terbatas | |
| Audit log | ≥ 5 tahun 💡 | |
| Log aplikasi | 30–90 hari, tanpa PII | |
