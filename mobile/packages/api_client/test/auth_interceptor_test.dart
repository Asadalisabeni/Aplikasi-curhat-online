import 'dart:convert';
import 'dart:typed_data';

import 'package:api_client/api_client.dart';
import 'package:dio/dio.dart';
import 'package:test/test.dart';

/// Minimal fake backend: /me requires "Bearer new", /auth/refresh swaps old→new once.
class FakeBackend implements HttpClientAdapter {
  int refreshCalls = 0;
  bool refreshFails = false;

  @override
  Future<ResponseBody> fetch(
    RequestOptions o,
    Stream<Uint8List>? body,
    Future<void>? cancel,
  ) async {
    ResponseBody json(int status, Object data) => ResponseBody.fromString(
      jsonEncode(data),
      status,
      headers: {
        Headers.contentTypeHeader: [
          status >= 400 ? 'application/problem+json' : 'application/json',
        ],
      },
    );

    if (o.path == '/auth/refresh') {
      refreshCalls++;
      if (refreshFails) {
        return json(401, {
          'type': 'x/problems/invalid-refresh-token',
          'title': 't',
          'status': 401,
        });
      }
      return json(200, {
        'data': {
          'tokens': {'access_token': 'new', 'refresh_token': 'r2'},
        },
      });
    }

    if (o.headers['Authorization'] == 'Bearer new') {
      return json(200, {'ok': true});
    }
    return json(401, {
      'type': 'x/problems/unauthenticated',
      'title': 't',
      'status': 401,
    });
  }

  @override
  void close({bool force = false}) {}
}

void main() {
  late InMemoryTokenStore store;
  late FakeBackend backend;
  late bool expired;

  Dio client() => createApiClient(
    baseUrl: 'https://api.test/api/v1',
    store: store,
    locale: () => 'id',
    onSessionExpired: () => expired = true,
    adapter: backend,
  );

  setUp(() async {
    store = InMemoryTokenStore();
    await store.save(accessToken: 'old', refreshToken: 'r1');
    backend = FakeBackend();
    expired = false;
  });

  test('refreshes once on 401 and retries the request', () async {
    final res = await client().get<dynamic>('/me');

    expect(res.statusCode, 200);
    expect(await store.readRefreshToken(), 'r2');
    expect(backend.refreshCalls, 1);
  });

  test('concurrent 401s share a single refresh call', () async {
    final dio = client();
    await Future.wait([
      dio.get<dynamic>('/me'),
      dio.get<dynamic>('/me'),
      dio.get<dynamic>('/me'),
    ]);

    expect(backend.refreshCalls, 1);
  });

  test('clears tokens and signals expiry when refresh fails', () async {
    backend.refreshFails = true;

    await expectLater(
      client().get<dynamic>('/me'),
      throwsA(isA<DioException>()),
    );
    expect(await store.readAccessToken(), isNull);
    expect(expired, isTrue);
  });

  test('maps problem+json into ApiProblem', () async {
    backend.refreshFails = true;
    try {
      await client().get<dynamic>('/me');
      fail('should throw');
    } on DioException catch (e) {
      expect(e.error, isA<ApiProblem>());
      expect((e.error! as ApiProblem).slug, 'unauthenticated');
    }
  });
}
