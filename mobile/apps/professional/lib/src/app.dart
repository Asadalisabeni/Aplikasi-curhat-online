import 'package:app_core/app_core.dart';
import 'package:design_system/design_system.dart';
import 'package:material_ui/material_ui.dart';

import 'home/pro_home.dart';
import 'onboarding/document_source.dart';

class ProApp extends StatelessWidget {
  const ProApp({
    super.key,
    required this.services,
    required this.session,
    required this.documents,
  });

  final AppServices services;
  final Session session;
  final DocumentSource documents;

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'Platform Pro',
      theme: AppTheme.light(),
      locale: const Locale('id'),
      supportedLocales: const [Locale('id'), Locale('en')],
      localizationsDelegates: GlobalMaterialLocalizations.delegates,
      home: ListenableBuilder(
        listenable: session,
        builder: (context, _) {
          if (session.isRestoring) {
            return const Scaffold(
              body: Center(child: CircularProgressIndicator()),
            );
          }
          if (!session.isSignedIn) {
            return LoginScreen(
              session: session,
              deviceName: 'Aplikasi profesional',
              intro:
                  'Masuk dengan akun Anda untuk mendaftar atau mengelola praktik.',
              popOnSuccess: false,
            );
          }
          return ProHome(
            services: services,
            session: session,
            documents: documents,
          );
        },
      ),
    );
  }
}
