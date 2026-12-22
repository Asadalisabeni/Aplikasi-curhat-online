/// Small helpers so model parsing stays readable under `strict-casts`.
typedef Json = Map<String, dynamic>;

Json dataOf(Object? body) => (body as Json)['data'] as Json;

List<Json> dataListOf(Object? body) =>
    ((body as Json)['data'] as List<dynamic>).cast<Json>();

List<String> stringList(Object? v) =>
    v == null ? const [] : (v as List<dynamic>).cast<String>();

DateTime? dateOrNull(Object? v) =>
    v == null ? null : DateTime.parse(v as String);
