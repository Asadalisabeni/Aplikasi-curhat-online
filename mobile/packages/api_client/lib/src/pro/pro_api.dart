import 'package:dio/dio.dart';

import '../api_problem.dart';
import '../json.dart';
import '../marketplace/models.dart';
import 'pro_models.dart';

/// Endpoints under `/pro` for the signed-in professional.
class ProApi {
  ProApi(this._dio);

  final Dio _dio;

  /// The application, or null when this account has not applied yet.
  Future<Application?> application() async {
    try {
      final res = await _dio.get<Json>('/pro/application');
      return Application.fromJson(dataOf(res.data));
    } on DioException catch (e) {
      final problem = e.error;
      if (problem is ApiProblem && problem.slug == 'not-a-professional') {
        return null;
      }
      rethrow;
    }
  }

  Future<Application> apply(ApplicationDraft draft) =>
      _application(_dio.post<Json>('/pro/application', data: draft.toJson()));

  Future<Application> update(ApplicationDraft draft) =>
      _application(_dio.patch<Json>('/pro/application', data: draft.toJson()));

  Future<Application> submit() =>
      _application(_dio.post<Json>('/pro/application/submit'));

  Future<Application> setAcceptingBookings(bool accepting) => _application(
    _dio.patch<Json>('/pro/status', data: {'accepting_bookings': accepting}),
  );

  Future<void> addCredential(CredentialUpload upload) async {
    String? date(DateTime? d) => d?.toIso8601String().substring(0, 10);

    await _dio.post<Json>(
      '/pro/credentials',
      data: FormData.fromMap({
        'type': upload.type.wire,
        'number': upload.number,
        'issuer': upload.issuer,
        'issued_on': ?date(upload.issuedOn),
        'expires_on': ?date(upload.expiresOn),
        'file': MultipartFile.fromBytes(
          upload.bytes,
          filename: upload.filename,
        ),
      }),
    );
  }

  Future<void> removeCredential(String id) =>
      _dio.delete<void>('/pro/credentials/$id');

  Future<List<Offering>> offerings() async {
    final res = await _dio.get<Json>('/pro/offerings');
    return dataListOf(res.data).map(Offering.fromJson).toList();
  }

  Future<List<Offering>> replaceOfferings(List<OfferingDraft> offerings) async {
    final res = await _dio.put<Json>(
      '/pro/offerings',
      data: {'offerings': offerings.map((o) => o.toJson()).toList()},
    );
    return dataListOf(res.data).map(Offering.fromJson).toList();
  }

  Future<WeeklySchedule> schedule() async {
    final data = dataOf((await _dio.get<Json>('/pro/availability/rules')).data);
    return WeeklySchedule(
      timezone: data['timezone'] as String,
      rules: (data['rules'] as List<dynamic>)
          .cast<Json>()
          .map(AvailabilityRule.fromJson)
          .toList(),
    );
  }

  Future<void> replaceSchedule(List<AvailabilityRule> rules) => _dio.put<void>(
    '/pro/availability/rules',
    data: {'rules': rules.map((r) => r.toJson()).toList()},
  );

  Future<List<BlockedPeriod>> blockedPeriods() async {
    final res = await _dio.get<Json>('/pro/availability/exceptions');
    return dataListOf(res.data).map(BlockedPeriod.fromJson).toList();
  }

  Future<BlockedPeriod> addBlockedPeriod({
    required DateTime startsAt,
    required DateTime endsAt,
    String? reason,
  }) async {
    final res = await _dio.post<Json>(
      '/pro/availability/exceptions',
      data: {
        'starts_at': startsAt.toUtc().toIso8601String(),
        'ends_at': endsAt.toUtc().toIso8601String(),
        'reason': ?reason,
      },
    );
    return BlockedPeriod.fromJson(dataOf(res.data));
  }

  Future<void> removeBlockedPeriod(String id) =>
      _dio.delete<void>('/pro/availability/exceptions/$id');

  Future<List<ScheduledSession>> upcomingSessions() async {
    final res = await _dio.get<Json>('/pro/appointments');
    return dataListOf(res.data).map(ScheduledSession.fromJson).toList();
  }

  Future<Application> _application(Future<Response<Json>> request) async =>
      Application.fromJson(dataOf((await request).data));
}
