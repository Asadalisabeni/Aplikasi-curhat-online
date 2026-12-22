import 'dart:async';

import 'package:dio/dio.dart';

import 'token_store.dart';

/// Adds the bearer token and transparently rotates it once on 401.
///
/// Concurrent 401s share a single refresh call: refresh tokens are single-use and the backend
/// revokes the whole session if a spent token is replayed.
class AuthInterceptor extends QueuedInterceptor {
  AuthInterceptor({
    required this.store,
    required this.refreshDio,
    required this.onSessionExpired,
  });

  final TokenStore store;

  /// A Dio without this interceptor, used only for /auth/refresh.
  final Dio refreshDio;
  final FutureOr<void> Function() onSessionExpired;

  static const _retriedKey = 'auth_retried';

  @override
  Future<void> onRequest(
    RequestOptions options,
    RequestInterceptorHandler handler,
  ) async {
    final token = await store.readAccessToken();
    if (token != null) {
      options.headers['Authorization'] = 'Bearer $token';
    }
    handler.next(options);
  }

  @override
  Future<void> onError(
    DioException err,
    ErrorInterceptorHandler handler,
  ) async {
    final request = err.requestOptions;
    final isUnauthorized = err.response?.statusCode == 401;

    if (!isUnauthorized ||
        request.extra[_retriedKey] == true ||
        request.path.contains('/auth/')) {
      return handler.next(err);
    }

    final sentToken = (request.headers['Authorization'] as String?)
        ?.replaceFirst('Bearer ', '');
    final currentToken = await store.readAccessToken();

    // Another queued request may already have refreshed.
    if (currentToken == null || currentToken == sentToken) {
      final refreshed = await _refresh();
      if (!refreshed) {
        await store.clear();
        await onSessionExpired();
        return handler.next(err);
      }
    }

    final newToken = await store.readAccessToken();
    request.headers['Authorization'] = 'Bearer $newToken';
    request.extra[_retriedKey] = true;

    try {
      handler.resolve(await refreshDio.fetch<dynamic>(request));
    } on DioException catch (e) {
      handler.next(e);
    }
  }

  Future<bool> _refresh() async {
    final refreshToken = await store.readRefreshToken();
    if (refreshToken == null) return false;

    try {
      final res = await refreshDio.post<Map<String, dynamic>>(
        '/auth/refresh',
        data: {'refresh_token': refreshToken},
      );
      final tokens =
          (res.data!['data'] as Map<String, dynamic>)['tokens']
              as Map<String, dynamic>;
      await store.save(
        accessToken: tokens['access_token'] as String,
        refreshToken: tokens['refresh_token'] as String,
      );
      return true;
    } on DioException {
      return false;
    }
  }
}
