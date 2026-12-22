import 'package:app_core/app_core.dart';
import 'package:material_ui/material_ui.dart';

import 'src/app.dart';

void main() {
  late final Session session;
  final services = AppServices(
    baseUrl: AppServices.configuredBaseUrl,
    tokens: SecureTokenStore(),
    onSessionExpired: () => session.expired(),
  );
  session = Session(services.auth)..restore();
  runApp(ClientApp(services: services, session: session));
}
