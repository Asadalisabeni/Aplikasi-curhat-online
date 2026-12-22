import 'package:dio/dio.dart';

import '../json.dart';
import 'models.dart';

/// The signed-in client's appointments.
class BookingApi {
  BookingApi(this._dio);

  final Dio _dio;

  /// Holds a slot until payment (Phase 6). Pass the same [idempotencyKey] when retrying.
  Future<Appointment> hold({
    required String professionalId,
    required String offeringId,
    required DateTime startsAt,
    required String idempotencyKey,
  }) async {
    final res = await _dio.post<Json>(
      '/appointments',
      data: {
        'professional_id': professionalId,
        'offering_id': offeringId,
        'starts_at': startsAt.toUtc().toIso8601String(),
      },
      options: Options(headers: {'Idempotency-Key': idempotencyKey}),
    );
    return Appointment.fromJson(dataOf(res.data));
  }

  Future<List<Appointment>> list(AppointmentFilter filter) async {
    final res = await _dio.get<Json>(
      '/appointments',
      queryParameters: {'status': filter.name},
    );
    return dataListOf(res.data).map(Appointment.fromJson).toList();
  }

  Future<Appointment> cancel(
    String id, {
    required String idempotencyKey,
    String? reason,
  }) async {
    final res = await _dio.post<Json>(
      '/appointments/$id/cancel',
      data: {'reason': ?reason},
      options: Options(headers: {'Idempotency-Key': idempotencyKey}),
    );
    return Appointment.fromJson(dataOf(res.data));
  }
}
