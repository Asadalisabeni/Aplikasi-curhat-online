import 'dart:async';

import 'package:dio/dio.dart';

import 'api_problem.dart';
import 'auth_interceptor.dart';
import 'token_store.dart';

/// Builds the app's Dio: base URL, locale, timeouts, auth refresh, problem+json mapping.
Dio createApiClient({
  required String baseUrl,
  required TokenStore store,
  required String Function() locale,
  required FutureOr<void> Function() onSessionExpired,
  HttpClientAdapter? adapter,
}) {
  BaseOptions options() => BaseOptions(
    baseUrl: baseUrl,
    connectTimeout: const Duration(seconds: 10),
    receiveTimeout: const Duration(seconds: 20),
    headers: {'Accept': 'application/json'},
  );

  final refreshDio = Dio(options());
  final dio = Dio(options());
  if (adapter != null) {
    refreshDio.httpClientAdapter = adapter;
    dio.httpClientAdapter = adapter;
  }

  final localeInterceptor = InterceptorsWrapper(
    onRequest: (o, h) {
      o.headers['Accept-Language'] = locale();
      h.next(o);
    },
  );

  refreshDio.interceptors.add(localeInterceptor);
  dio.interceptors
    ..add(localeInterceptor)
    ..add(
      AuthInterceptor(
        store: store,
        refreshDio: refreshDio,
        onSessionExpired: onSessionExpired,
      ),
    )
    ..add(
      InterceptorsWrapper(
        onError: (e, h) {
          final data = e.response?.data;
          if (data is Map<String, dynamic> &&
              data.containsKey('type') &&
              data.containsKey('status')) {
            return h.next(e.copyWith(error: ApiProblem.fromJson(data)));
          }
          h.next(e);
        },
      ),
    );

  return dio;
}
