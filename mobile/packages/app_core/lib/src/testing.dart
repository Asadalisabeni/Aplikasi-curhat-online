import 'package:api_client/api_client.dart';
import 'package:api_client/testing.dart';

import 'app_services.dart';
import 'session.dart';

/// Services wired to a [FakeHttpAdapter]. Test-only (exported from `app_core/testing.dart`).
class TestHarness {
  TestHarness({bool signedIn = false, List<String> roles = const ['client']})
    : backend = FakeHttpAdapter(),
      tokens = InMemoryTokenStore() {
    services = AppServices(
      baseUrl: 'https://api.test/api/v1',
      tokens: tokens,
      onSessionExpired: () => session.expired(),
      adapter: backend,
    );
    session = Session(services.auth);
    backend.on(
      'POST',
      '$api/auth/login',
      (_) => FakeResponse(200, Fixtures.loginResponse(roles: roles)),
    );
    backend.on(
      'GET',
      '$api/me',
      (_) => FakeResponse(200, {'data': Fixtures.user(roles: roles)}),
    );
    if (signedIn) {
      tokens.save(accessToken: 'access-1', refreshToken: 'refresh-1');
    }
  }

  static const api = '/api/v1';

  final FakeHttpAdapter backend;
  final InMemoryTokenStore tokens;
  late final AppServices services;
  late final Session session;
}
