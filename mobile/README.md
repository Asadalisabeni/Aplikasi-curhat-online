# Mobile (Flutter workspace)

Two store apps from one workspace (ADR-0002): `apps/client`, `apps/professional`, sharing:

| Package | Contents |
|---|---|
| `packages/design_system` | Tokens, theme, `AsyncStateView` (loading/empty/offline/error/content) |
| `packages/api_client` | Dio client (token refresh, problem+json), typed APIs and models; `testing.dart` = fake backend + fixtures for tests |
| `packages/app_core` | Session, secure token store, sign-in screen, Indonesian formatting, error mapping |

Status: Phase 4 screens done and covered by widget tests; not yet run on a device. Platform folders (`android/`, `ios/`) are generated with `flutter create --platforms=android,ios .` inside each app once bundle IDs are decided (D-15).

```powershell
cd mobile
flutter pub get
dart format --output=none --set-exit-if-changed .
flutter analyze
cd packages/api_client; dart test; cd ../..
foreach ($p in packages/design_system,packages/app_core,apps/client,apps/professional) { Push-Location $p; flutter test; Pop-Location }
```

Run against a backend: `flutter run --dart-define=API_BASE_URL=http://<host>:8000/api/v1` (the default, `10.0.2.2`, is the host machine as seen from the Android emulator).
