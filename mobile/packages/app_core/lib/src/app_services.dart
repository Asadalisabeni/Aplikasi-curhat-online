import 'package:api_client/api_client.dart';
import 'package:dio/dio.dart';

/// Everything screens need from the backend, built once at start-up and passed down.
class AppServices {
  AppServices({
    required String baseUrl,
    required this.tokens,
    required void Function() onSessionExpired,
    HttpClientAdapter? adapter,
    String Function()? locale,
  }) : dio = createApiClient(
         baseUrl: baseUrl,
         store: tokens,
         locale: locale ?? () => 'id',
         onSessionExpired: onSessionExpired,
         adapter: adapter,
       ) {
    auth = AuthApi(dio, tokens);
    discovery = DiscoveryApi(dio);
    booking = BookingApi(dio);
    pro = ProApi(dio);
  }

  /// API root, e.g. `https://api.example.com/api/v1`. Set per build with
  /// `--dart-define=API_BASE_URL=...`; the default only works against a local backend.
  static const configuredBaseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'http://10.0.2.2:8000/api/v1',
  );

  final TokenStore tokens;
  final Dio dio;
  late final AuthApi auth;
  late final DiscoveryApi discovery;
  late final BookingApi booking;
  late final ProApi pro;
}
