import 'package:api_client/api_client.dart';
import 'package:app_core/app_core.dart';
import 'package:design_system/design_system.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('formats rupiah from minor units', () {
    expect(Fmt.money(const Money(25000000, 'IDR')), 'Rp250.000');
    expect(Fmt.money(const Money(500000000, 'IDR')), 'Rp5.000.000');
    expect(Fmt.money(const Money(150050, 'IDR')), 'Rp1.500,50');
  });

  test('parses whole rupiah input into minor units', () {
    expect(Fmt.rupiahToMinor('250.000'), 25000000);
    expect(Fmt.rupiahToMinor('Rp 75000'), 7500000);
    expect(Fmt.rupiahToMinor(''), isNull);
  });

  test('formats Indonesian dates', () {
    final t = DateTime(2027, 3, 2, 9, 5);
    expect(Fmt.date(t), 'Selasa, 2 Maret 2027');
    expect(Fmt.time(t), '09.05');
    expect(Fmt.shortDay(t), 'Sel 2');
  });

  group('errors', () {
    final req = RequestOptions(path: '/x');

    test('shows the localised backend detail', () {
      final e = DioException(
        requestOptions: req,
        error: const ApiProblem(
          type: 't/slot-unavailable',
          title: 'Slot',
          status: 409,
          detail: 'Waktu ini sudah tidak tersedia.',
        ),
      );
      expect(messageFor(e), 'Waktu ini sudah tidak tersedia.');
      expect(stateForError<int>(e), isA<Failure<int>>());
    });

    test('maps connection errors to the offline state', () {
      final e = DioException.connectionError(requestOptions: req, reason: 'x');
      expect(stateForError<int>(e), isA<Offline<int>>());
    });

    test('never shows raw exception text', () {
      expect(
        messageFor(StateError('http://internal/stack')),
        isNot(contains('http')),
      );
    });
  });
}
