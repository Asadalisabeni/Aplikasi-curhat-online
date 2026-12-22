import 'package:design_system/design_system.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';

/// Phase 3 skeleton. Auth flow, routing guards, secure token storage and l10n generation
/// are the next Flutter tasks (docs/06-delivery/phase-3-status.md).
void main() => runApp(const App());

class App extends StatelessWidget {
  const App({super.key});

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'Platform Pro',
      theme: AppTheme.light(),
      locale: const Locale('id'),
      supportedLocales: const [Locale('id'), Locale('en')],
      localizationsDelegates: GlobalMaterialLocalizations.delegates,
      home: const HomePlaceholder(),
    );
  }
}

class HomePlaceholder extends StatelessWidget {
  const HomePlaceholder({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Platform Pro'),
        actions: [EmergencyHelpButton(label: 'Bantuan', onPressed: () {})],
      ),
      body: const AsyncStateView<void>(
        state: Empty(),
        builder: _noop,
        emptyMessage: 'Dashboard profesional',
        offlineMessage: 'Anda sedang offline',
        retryLabel: 'Coba lagi',
      ),
    );
  }

  static Widget _noop(BuildContext context, void _) => const SizedBox.shrink();
}
