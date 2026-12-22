import 'package:app_core/app_core.dart';
import 'package:design_system/design_system.dart';
import 'package:material_ui/material_ui.dart';

import 'appointments/appointments_screen.dart';
import 'discovery/discovery_screen.dart';

class ClientApp extends StatelessWidget {
  const ClientApp({super.key, required this.services, required this.session});

  final AppServices services;
  final Session session;

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'Platform',
      theme: AppTheme.light(),
      locale: const Locale('id'),
      supportedLocales: const [Locale('id'), Locale('en')],
      localizationsDelegates: GlobalMaterialLocalizations.delegates,
      home: ClientHome(services: services, session: session),
    );
  }
}

class ClientHome extends StatefulWidget {
  const ClientHome({super.key, required this.services, required this.session});

  final AppServices services;
  final Session session;

  @override
  State<ClientHome> createState() => _ClientHomeState();
}

class _ClientHomeState extends State<ClientHome> {
  int _tab = 0;

  @override
  Widget build(BuildContext context) {
    final pages = [
      DiscoveryScreen(services: widget.services, session: widget.session),
      AppointmentsScreen(services: widget.services, session: widget.session),
    ];
    return Scaffold(
      body: IndexedStack(index: _tab, children: pages),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _tab,
        onDestinationSelected: (i) => setState(() => _tab = i),
        destinations: const [
          NavigationDestination(icon: Icon(Icons.search), label: 'Cari'),
          NavigationDestination(
            icon: Icon(Icons.event_note_outlined),
            label: 'Janji saya',
          ),
        ],
      ),
    );
  }
}

/// Signs the user in first if needed. Returns whether they are signed in afterwards.
Future<bool> ensureSignedIn(
  BuildContext context,
  AppServices services,
  Session session, {
  String? intro,
}) async {
  if (session.isSignedIn) return true;
  final ok = await Navigator.of(context).push<bool>(
    MaterialPageRoute(
      builder: (_) => LoginScreen(
        session: session,
        deviceName: 'Aplikasi klien',
        intro: intro,
      ),
    ),
  );
  return ok ?? false;
}
