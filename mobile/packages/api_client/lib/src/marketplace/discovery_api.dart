import 'package:dio/dio.dart';

import '../json.dart';
import 'models.dart';

/// Public professional discovery (no login needed).
class DiscoveryApi {
  DiscoveryApi(this._dio);

  final Dio _dio;

  Future<ResultPage<ProfessionalProfile>> search(
    ProfessionalQuery query, {
    int page = 1,
  }) async {
    final res = await _dio.get<Json>(
      '/professionals',
      queryParameters: query.toQuery(page: page),
    );
    final meta = res.data!['meta'] as Json?;
    final items = dataListOf(
      res.data,
    ).map(ProfessionalProfile.fromJson).toList();
    final lastPage = meta?['last_page'] as int? ?? page;
    return ResultPage(items, page: page, hasMore: page < lastPage);
  }

  Future<ProfessionalProfile> profile(String id) async {
    final res = await _dio.get<Json>('/professionals/$id');
    return ProfessionalProfile.fromJson(dataOf(res.data));
  }

  Future<List<CodeName>> categories() async {
    final res = await _dio.get<Json>('/categories');
    return dataListOf(res.data).map(CodeName.fromJson).toList();
  }

  Future<List<CodeName>> specializations() async {
    final res = await _dio.get<Json>('/specializations');
    return dataListOf(res.data).map(CodeName.fromJson).toList();
  }

  /// Bookable start times between [from] and [to] (the server caps the window at 31 days).
  Future<Availability> availability({
    required String professionalId,
    required String offeringId,
    required DateTime from,
    required DateTime to,
  }) async {
    final res = await _dio.get<Json>(
      '/professionals/$professionalId/availability',
      queryParameters: {
        'offering_id': offeringId,
        'from': from.toUtc().toIso8601String(),
        'to': to.toUtc().toIso8601String(),
      },
    );
    return Availability.fromJson(dataOf(res.data));
  }
}
