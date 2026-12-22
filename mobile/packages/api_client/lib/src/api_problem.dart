/// RFC 9457 problem returned by the backend (docs/02-architecture/api-architecture.md §1).
class ApiProblem implements Exception {
  const ApiProblem({
    required this.type,
    required this.title,
    required this.status,
    this.detail,
    this.errors = const {},
    this.requestId,
  });

  factory ApiProblem.fromJson(Map<String, dynamic> json) {
    final rawErrors = json['errors'];
    return ApiProblem(
      type: (json['type'] as String?) ?? 'about:blank',
      title: (json['title'] as String?) ?? '',
      status: (json['status'] as int?) ?? 0,
      detail: json['detail'] as String?,
      errors: rawErrors is Map<String, dynamic>
          ? rawErrors.map(
              (k, v) => MapEntry(k, (v as List<dynamic>).cast<String>()),
            )
          : const {},
      requestId: json['request_id'] as String?,
    );
  }

  final String type;
  final String title;
  final int status;
  final String? detail;
  final Map<String, List<String>> errors;
  final String? requestId;

  /// Last path segment of [type], e.g. "invalid-refresh-token".
  String get slug => type.split('/').last;

  @override
  String toString() => 'ApiProblem($status $slug)';
}
