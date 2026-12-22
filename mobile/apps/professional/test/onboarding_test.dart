import 'dart:async';

import 'package:app_core/testing.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:professional_app/src/app.dart';
import 'package:professional_app/src/onboarding/document_source.dart';

const api = TestHarness.api;

class FakeDocuments implements DocumentSource {
  @override
  Future<PickedDocument?> pick() async =>
      const PickedDocument([0xFF, 0xD8, 0xFF], 'sipp.jpg');
}

Future<TestHarness> pumpApp(
  WidgetTester tester, {
  required Object? application,
}) async {
  final h = TestHarness(
    signedIn: true,
    roles: const ['client', 'professional'],
  );
  h.backend.on(
    'GET',
    '$api/pro/application',
    (_) => application == null
        ? FakeResponse.problem(404, 'not-a-professional')
        : FakeResponse(200, {'data': application}),
  );
  unawaited(
    h.session.restore(),
  ); // completes while the tester pumps (fake async zone)
  await tester.pumpWidget(
    ProApp(
      services: h.services,
      session: h.session,
      documents: FakeDocuments(),
    ),
  );
  await tester.pumpAndSettle();
  return h;
}

void main() {
  testWidgets('shows sign-in when there is no session', (tester) async {
    final h = TestHarness();
    unawaited(
      h.session.restore(),
    ); // completes while the tester pumps (fake async zone)
    await tester.pumpWidget(
      ProApp(
        services: h.services,
        session: h.session,
        documents: FakeDocuments(),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.widgetWithText(FilledButton, 'Masuk'), findsOneWidget);
  });

  testWidgets('a new applicant sees the onboarding steps (#2)', (tester) async {
    await pumpApp(tester, application: null);

    expect(find.text('Bergabung sebagai profesional'), findsOneWidget);
    expect(find.text('Verifikasi nomor telepon'), findsOneWidget);
    expect(find.text('Isi profil profesional'), findsOneWidget);
  });

  testWidgets('submitting an incomplete application lists what is missing', (
    tester,
  ) async {
    final h = await pumpApp(tester, application: Fixtures.application());
    h.backend.on(
      'POST',
      '$api/pro/application/submit',
      (_) => FakeResponse.problem(
        422,
        'application-incomplete',
        detail: 'Pendaftaran belum lengkap.',
        errors: {
          'credentials': ['Unggah izin praktik yang masih berlaku.'],
        },
      ),
    );

    await tester.tap(find.text('Kirim untuk verifikasi'));
    await tester.pumpAndSettle();

    expect(
      find.textContaining('Unggah izin praktik yang masih berlaku.'),
      findsOneWidget,
    );
  });

  testWidgets('a rejected applicant sees the reason', (tester) async {
    await pumpApp(
      tester,
      application: Fixtures.application(
        status: 'rejected',
        rejectionReason: 'Nama pada SIPP tidak sesuai.',
      ),
    );

    expect(find.text('Perlu perbaikan'), findsOneWidget);
    expect(find.text('Nama pada SIPP tidak sesuai.'), findsOneWidget);
  });

  testWidgets('bookings can be opened only once verified (#3)', (tester) async {
    final h = await pumpApp(
      tester,
      application: Fixtures.application(status: 'submitted'),
    );
    expect(find.text('Terima pemesanan'), findsNothing);
    expect(find.text('Kirim untuk verifikasi'), findsNothing);

    h.backend
      ..on(
        'GET',
        '$api/pro/application',
        (_) => FakeResponse(200, {
          'data': Fixtures.application(status: 'verified'),
        }),
      )
      ..on(
        'GET',
        '$api/pro/appointments',
        (_) => const FakeResponse(200, {'data': <Object>[]}),
      )
      ..on(
        'PATCH',
        '$api/pro/status',
        (_) => FakeResponse(200, {
          'data': Fixtures.application(status: 'verified', accepting: true),
        }),
      );
    await tester.drag(find.byType(ListView).first, const Offset(0, 300));
    await tester.pumpAndSettle();

    await tester.tap(find.text('Terima pemesanan'));
    await tester.pumpAndSettle();

    expect(h.backend.requestsTo('PATCH', '$api/pro/status').single.body, {
      'accepting_bookings': true,
    });
    expect(find.text('Pemesanan dibuka'), findsOneWidget);
  });

  testWidgets('uploads a licence with expiry date and document', (
    tester,
  ) async {
    final h = await pumpApp(tester, application: Fixtures.application());
    h.backend.on(
      'POST',
      '$api/pro/credentials',
      (_) => const FakeResponse(201, {'data': {}}),
    );

    await tester.tap(find.text('Dokumen izin praktik'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Tambah dokumen'));
    await tester.pumpAndSettle();

    await tester.enterText(
      find.widgetWithText(TextFormField, 'Nomor dokumen'),
      'SIPP-0123-4567-8821',
    );
    await tester.enterText(
      find.widgetWithText(TextFormField, 'Penerbit'),
      'Dinas Kesehatan',
    );
    await tester.tap(find.text('Unggah'));
    await tester.pumpAndSettle();
    expect(find.text('Isi tanggal berlaku izin praktik'), findsOneWidget);
    expect(h.backend.requestsTo('POST', '$api/pro/credentials'), isEmpty);

    await tester.tap(find.text('Berlaku sampai'));
    await tester.pumpAndSettle();
    // Confirm button of the date picker (its label is localised).
    await tester.tap(find.byType(TextButton).last);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Foto atau pindaian dokumen'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Unggah'));
    await tester.pumpAndSettle();

    expect(h.backend.requestsTo('POST', '$api/pro/credentials'), hasLength(1));
  });

  testWidgets('saves services with prices in minor units', (tester) async {
    final h = await pumpApp(tester, application: Fixtures.application());
    h.backend
      ..on(
        'GET',
        '$api/pro/offerings',
        (_) => FakeResponse(200, {
          'data': [Fixtures.offering()],
        }),
      )
      ..on(
        'PUT',
        '$api/pro/offerings',
        (_) => FakeResponse(200, {
          'data': [Fixtures.offering(price: 30000000)],
        }),
      );

    await tester.tap(find.text('Layanan dan tarif'));
    await tester.pumpAndSettle();
    await tester.enterText(
      find.widgetWithText(TextField, 'Tarif per sesi'),
      '300.000',
    );
    await tester.tap(find.text('Simpan'));
    await tester.pumpAndSettle();

    expect(h.backend.requestsTo('PUT', '$api/pro/offerings').single.body, {
      'offerings': [
        {'method': 'video', 'duration_min': 60, 'price_minor': 30000000},
      ],
    });
  });
}
