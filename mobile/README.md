# Mobile (Flutter workspace)

Two store apps from one workspace (ADR-0002): `apps/client`, `apps/professional`, sharing `packages/design_system` and `packages/api_client`.

> **Status:** written without a local Flutter SDK — not yet compiled or tested. The first CI run (`.github/workflows/mobile-ci.yml`) is the first real verification. Platform folders (`android/`, `ios/`) are generated with `flutter create --platforms=android,ios .` inside each app once bundle IDs are decided (depends on brand, D-15).

```powershell
cd mobile
flutter pub get
flutter analyze
flutter test packages/design_system
dart test packages/api_client
```
