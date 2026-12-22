import 'package:design_system/design_system.dart';
import 'package:material_ui/material_ui.dart';
import 'package:flutter_test/flutter_test.dart';

Widget _wrap(Widget child) => MaterialApp(
  theme: AppTheme.light(),
  home: Scaffold(body: child),
);

void main() {
  AsyncStateView<String> view(
    ViewState<String> state, {
    VoidCallback? onRetry,
  }) => AsyncStateView<String>(
    state: state,
    builder: (_, data) => Text('data:$data'),
    emptyMessage: 'Kosong',
    offlineMessage: 'Anda sedang offline',
    retryLabel: 'Coba lagi',
    onRetry: onRetry,
  );

  testWidgets('renders content', (tester) async {
    await tester.pumpWidget(_wrap(view(const Content('x'))));
    expect(find.text('data:x'), findsOneWidget);
  });

  testWidgets('renders empty and offline states', (tester) async {
    await tester.pumpWidget(_wrap(view(const Empty())));
    expect(find.text('Kosong'), findsOneWidget);

    await tester.pumpWidget(_wrap(view(const Offline())));
    expect(find.text('Anda sedang offline'), findsOneWidget);
  });

  testWidgets('failure offers retry', (tester) async {
    var retried = false;
    await tester.pumpWidget(
      _wrap(view(const Failure('Gagal memuat'), onRetry: () => retried = true)),
    );
    await tester.tap(find.text('Coba lagi'));
    expect(retried, isTrue);
  });
}
