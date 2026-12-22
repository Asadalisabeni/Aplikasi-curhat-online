import 'dart:async';

import 'package:app_core/app_core.dart';
import 'package:app_core/testing.dart';
import 'package:client_app/src/app.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';

const api = TestHarness.api;
final slot1 = DateTime.utc(2027, 3, 2, 2);
final slot2 = DateTime.utc(2027, 3, 2, 3);

TestHarness harness({bool signedIn = false}) {
  final h = TestHarness(signedIn: signedIn);
  h.backend
    ..on(
      'GET',
      '$api/categories',
      (_) => const FakeResponse(200, {
        'data': [
          {'code': 'psychologist', 'name': 'Psikolog'},
          {'code': 'counselor', 'name': 'Konselor'},
        ],
      }),
    )
    ..on(
      'GET',
      '$api/professionals',
      (_) => FakeResponse(200, Fixtures.page([Fixtures.professional()])),
    )
    ..on(
      'GET',
      '$api/professionals/pro-1',
      (_) => FakeResponse(200, {'data': Fixtures.professional()}),
    )
    ..on(
      'GET',
      '$api/professionals/pro-1/availability',
      (_) => FakeResponse(200, {
        'data': {
          'timezone': 'Asia/Jakarta',
          'duration_min': 60,
          'slots': [slot1.toIso8601String(), slot2.toIso8601String()],
        },
      }),
    )
    ..on(
      'POST',
      '$api/appointments',
      (_) => FakeResponse(201, {'data': Fixtures.appointment()}),
    )
    ..on(
      'GET',
      '$api/appointments',
      (_) => const FakeResponse(200, {'data': <Object>[]}),
    );
  return h;
}

Future<void> pumpApp(WidgetTester tester, TestHarness h) async {
  unawaited(
    h.session.restore(),
  ); // completes while the tester pumps (fake async zone)
  await tester.pumpWidget(ClientApp(services: h.services, session: h.session));
  await tester.pumpAndSettle();
}

Future<void> openSlotPicker(WidgetTester tester) async {
  await tester.tap(find.text('Rina Pratama, M.Psi., Psikolog'));
  await tester.pumpAndSettle();
  await tester.tap(find.text('Video · 60 menit'));
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('lists verified professionals and filters by method (#4)', (
    tester,
  ) async {
    final h = harness();
    await pumpApp(tester, h);

    expect(find.text('Rina Pratama, M.Psi., Psikolog'), findsOneWidget);
    expect(find.text('Mulai Rp250.000'), findsOneWidget);
    expect(
      find.text('Psikolog'),
      findsOneWidget,
    ); // category filter from the API

    await tester.tap(find.widgetWithText(FilterChip, 'Video'));
    await tester.pumpAndSettle();

    expect(
      h.backend.requestsTo('GET', '$api/professionals').last.query['method'],
      'video',
    );
  });

  testWidgets('books a slot with an Idempotency-Key and shows the hold (#5)', (
    tester,
  ) async {
    final h = harness(signedIn: true);
    await pumpApp(tester, h);
    await openSlotPicker(tester);

    await tester.tap(find.text(Fmt.time(slot1)));
    await tester.pumpAndSettle();
    await tester.tap(find.textContaining('Pesan '));
    await tester.pumpAndSettle();

    final sent = h.backend.requestsTo('POST', '$api/appointments').single;
    expect(sent.headers['Idempotency-Key'], isNotEmpty);
    expect((sent.body! as Map)['starts_at'], slot1.toIso8601String());
    expect(find.text('Jadwal Anda kami tahan'), findsOneWidget);
    expect(find.textContaining('Pembayaran belum tersedia'), findsOneWidget);
  });

  testWidgets('asks a signed-out user to sign in before booking', (
    tester,
  ) async {
    final h = harness();
    await pumpApp(tester, h);
    await openSlotPicker(tester);

    await tester.tap(find.text(Fmt.time(slot1)));
    await tester.pumpAndSettle();
    await tester.tap(find.textContaining('Pesan '));
    await tester.pumpAndSettle();

    expect(find.text('Masuk'), findsWidgets);
    expect(h.backend.requestsTo('POST', '$api/appointments'), isEmpty);

    await tester.enterText(
      find.widgetWithText(TextFormField, 'Email'),
      'rina@example.test',
    );
    await tester.enterText(
      find.widgetWithText(TextFormField, 'Kata sandi'),
      'secret-pass',
    );
    await tester.tap(find.widgetWithText(FilledButton, 'Masuk'));
    await tester.pumpAndSettle();

    expect(find.text('Jadwal Anda kami tahan'), findsOneWidget);
    expect(await h.tokens.readAccessToken(), 'access-1');
  });

  testWidgets('a taken slot shows the reason and refreshes the times (#6)', (
    tester,
  ) async {
    final h = harness(signedIn: true);
    h.backend.on(
      'POST',
      '$api/appointments',
      (_) => FakeResponse.problem(
        409,
        'slot-unavailable',
        detail: 'Waktu ini sudah tidak tersedia.',
      ),
    );
    await pumpApp(tester, h);
    await openSlotPicker(tester);
    final loadsBefore = h.backend
        .requestsTo('GET', '$api/professionals/pro-1/availability')
        .length;

    await tester.tap(find.text(Fmt.time(slot1)));
    await tester.pumpAndSettle();
    await tester.tap(find.textContaining('Pesan '));
    await tester.pumpAndSettle();

    expect(find.text('Waktu ini sudah tidak tersedia.'), findsOneWidget);
    expect(
      h.backend
          .requestsTo('GET', '$api/professionals/pro-1/availability')
          .length,
      loadsBefore + 1,
    );
    expect(find.text('Jadwal Anda kami tahan'), findsNothing);
  });

  testWidgets('cancels an unpaid hold from My appointments', (tester) async {
    final h = harness(signedIn: true);
    var cancelled = false;
    h.backend
      ..on(
        'GET',
        '$api/appointments',
        (_) => FakeResponse(200, {
          'data': [if (!cancelled) Fixtures.appointment()],
        }),
      )
      ..on('POST', '$api/appointments/apt-1/cancel', (_) {
        cancelled = true;
        return FakeResponse(200, {
          'data': Fixtures.appointment(status: 'cancelled'),
        });
      });
    await pumpApp(tester, h);

    await tester.tap(find.text('Janji saya'));
    await tester.pumpAndSettle();
    expect(find.text('Rina Pratama, M.Psi., Psikolog'), findsWidgets);

    await tester.tap(find.widgetWithText(TextButton, 'Batalkan'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'Batalkan'));
    await tester.pumpAndSettle();

    expect(
      h.backend
          .requestsTo('POST', '$api/appointments/apt-1/cancel')
          .single
          .headers['Idempotency-Key'],
      isNotEmpty,
    );
    expect(find.text('Belum ada jadwal mendatang.'), findsOneWidget);
  });
}
