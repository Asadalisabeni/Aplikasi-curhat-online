import 'dart:async';

import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';

/// A recorded request, for assertions.
class RecordedRequest {
  const RecordedRequest(
    this.method,
    this.path,
    this.query,
    this.headers,
    this.body,
  );

  final String method;
  final String path;
  final Map<String, dynamic> query;
  final Map<String, dynamic> headers;
  final Object? body;
}

/// What a handler answers: a status and a JSON body.
class FakeResponse {
  const FakeResponse(this.status, [this.body]);

  /// RFC 9457 problem, as the backend sends it.
  factory FakeResponse.problem(
    int status,
    String slug, {
    String? detail,
    Map<String, List<String>> errors = const {},
  }) => FakeResponse(status, {
    'type': 'https://api.test/problems/$slug',
    'title': slug,
    'status': status,
    'detail': ?detail,
    if (errors.isNotEmpty) 'errors': errors,
  });

  final int status;
  final Object? body;
}

typedef FakeHandler = FutureOr<FakeResponse> Function(RecordedRequest request);

/// In-memory backend for tests: register handlers by "METHOD /path"; unknown routes answer 404.
///
/// Test-only. Exported from `package:api_client/testing.dart`, never from the main library.
class FakeHttpAdapter implements HttpClientAdapter {
  final Map<String, FakeHandler> _routes = {};
  final List<RecordedRequest> requests = [];

  /// Simulates no network for every request while true.
  bool offline = false;

  void on(String method, String path, FakeHandler handler) =>
      _routes['${method.toUpperCase()} $path'] = handler;

  List<RecordedRequest> requestsTo(String method, String path) => requests
      .where((r) => r.method == method.toUpperCase() && r.path == path)
      .toList();

  @override
  Future<ResponseBody> fetch(
    RequestOptions o,
    Stream<Uint8List>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    if (offline) {
      throw DioException.connectionError(
        requestOptions: o,
        reason: 'offline (fake)',
      );
    }
    final request = RecordedRequest(
      o.method.toUpperCase(),
      o.uri.path,
      o.queryParameters,
      o.headers,
      o.data is FormData ? o.data : o.data,
    );
    requests.add(request);

    final handler = _routes['${request.method} ${request.path}'];
    final res = handler == null
        ? FakeResponse.problem(404, 'not-found')
        : await handler(request);

    return ResponseBody.fromString(
      res.body == null ? '' : jsonEncode(res.body),
      res.status,
      headers: {
        Headers.contentTypeHeader: [
          res.status >= 400 ? 'application/problem+json' : 'application/json',
        ],
      },
    );
  }

  @override
  void close({bool force = false}) {}
}
