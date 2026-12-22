import 'package:dio/dio.dart';

import '../json.dart';
import '../token_store.dart';

class SignedInUser {
  const SignedInUser({
    required this.id,
    required this.email,
    required this.displayName,
    required this.phoneVerified,
    required this.roles,
  });

  factory SignedInUser.fromJson(Json j) => SignedInUser(
    id: j['id'] as String,
    email: j['email'] as String,
    displayName: j['display_name'] as String?,
    phoneVerified: j['phone_verified'] as bool? ?? false,
    roles: stringList(j['roles']),
  );

  final String id;
  final String email;
  final String? displayName;
  final bool phoneVerified;
  final List<String> roles;
}

class AuthApi {
  AuthApi(this._dio, this._store);

  final Dio _dio;
  final TokenStore _store;

  Future<SignedInUser> login({
    required String email,
    required String password,
    required String deviceName,
  }) async {
    final res = await _dio.post<Json>(
      '/auth/login',
      data: {'email': email, 'password': password, 'device_name': deviceName},
    );
    final data = dataOf(res.data);
    final tokens = data['tokens'] as Json;
    await _store.save(
      accessToken: tokens['access_token'] as String,
      refreshToken: tokens['refresh_token'] as String,
    );
    return SignedInUser.fromJson(data['user'] as Json);
  }

  /// The current user, or null when there is no valid session.
  Future<SignedInUser?> me() async {
    if (await _store.readAccessToken() == null) return null;
    try {
      final res = await _dio.get<Json>('/me');
      return SignedInUser.fromJson(dataOf(res.data));
    } on DioException catch (e) {
      if (e.response?.statusCode == 401) return null;
      rethrow;
    }
  }

  /// Sends a 6-digit code by SMS to [phoneE164] (e.g. +6281234567890).
  Future<void> sendPhoneCode(String phoneE164) =>
      _dio.post<void>('/auth/phone/send', data: {'phone': phoneE164});

  Future<SignedInUser> verifyPhone(String phoneE164, String code) async {
    final res = await _dio.post<Json>(
      '/auth/phone/verify',
      data: {'phone': phoneE164, 'code': code},
    );
    return SignedInUser.fromJson(dataOf(res.data));
  }

  Future<void> logout() async {
    try {
      await _dio.post<void>('/auth/logout');
    } on DioException {
      // The local session ends regardless; the server token expires on its own.
    } finally {
      await _store.clear();
    }
  }
}
