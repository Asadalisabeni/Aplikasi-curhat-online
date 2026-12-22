# ADR-0002: Satu workspace Flutter, dua aplikasi (klien & profesional)

- Status: **Diterima** · 22 Des 2026 (D-03, [DL-002](../decision-log.md#dl-002))
- Konteks: Master prompt mengizinkan satu app role-based atau pemisahan arsitektural agar bisa menjadi dua app.
- Keputusan: Dart workspace dengan `apps/client` dan `apps/professional` yang berbagi paket `core`, `design_system`, `api_client`, `auth`, `consultation`, `l10n`. Rilis sebagai dua aplikasi store (rekomendasi), tetapi struktur tetap memungkinkan digabung.
- Konsekuensi: (+) izin & ukuran app terpisah, UX fokus, risiko kebocoran fitur antar-role kecil. (−) dua listing store, dua review rilis.
