import 'package:api_client/api_client.dart';
import 'package:api_client/testing.dart';
import 'package:dio/dio.dart';
import 'package:test/test.dart';

void main() {
  late FakeHttpAdapter backend;
  late Dio dio;

  setUp(() {
    backend = FakeHttpAdapter();
    dio = createApiClient(
      baseUrl: 'https://api.test/api/v1',
      store: InMemoryTokenStore(),
      locale: () => 'id',
      onSessionExpired: () {},
      adapter: backend,
    );
  });

  group('DiscoveryApi', () {
    test('sends filters and parses a page of public profiles', () async {
      backend.on(
        'GET',
        '/api/v1/professionals',
        (_) => FakeResponse(
          200,
          Fixtures.page([Fixtures.professional()], lastPage: 2),
        ),
      );

      final page = await DiscoveryApi(dio).search(
        const ProfessionalQuery(
          text: ' cemas ',
          method: ConsultationMethod.video,
          sort: DiscoverySort.priceAsc,
        ),
      );

      final q = backend.requests.single.query;
      expect(q['q'], 'cemas');
      expect(q['method'], 'video');
      expect(q['sort'], 'price_asc');
      expect(q.containsKey('category'), isFalse);
      expect(page.hasMore, isTrue);
      expect(page.items.single.fromPrice, const Money(25000000, 'IDR'));
      expect(page.items.single.category.name, 'Psikolog');
    });

    test('ignores one-letter search text (the API requires two)', () {
      expect(
        const ProfessionalQuery(text: 'a').toQuery(page: 1),
        isNot(contains('q')),
      );
    });

    test('parses availability slots as UTC instants', () async {
      backend.on(
        'GET',
        '/api/v1/professionals/pro-1/availability',
        (_) => const FakeResponse(200, {
          'data': {
            'timezone': 'Asia/Jakarta',
            'duration_min': 60,
            'slots': ['2027-03-02T02:00:00Z'],
          },
        }),
      );

      final a = await DiscoveryApi(dio).availability(
        professionalId: 'pro-1',
        offeringId: 'off-video-60',
        from: DateTime.utc(2027, 3, 2),
        to: DateTime.utc(2027, 3, 3),
      );

      expect(a.slots.single, DateTime.utc(2027, 3, 2, 2));
      expect(a.slots.single.isUtc, isTrue);
    });
  });

  group('BookingApi', () {
    test(
      'sends the Idempotency-Key and maps a slot conflict to ApiProblem',
      () async {
        backend.on(
          'POST',
          '/api/v1/appointments',
          (_) => FakeResponse.problem(409, 'slot-unavailable'),
        );

        final key = newIdempotencyKey();
        final call = BookingApi(dio).hold(
          professionalId: 'pro-1',
          offeringId: 'off-video-60',
          startsAt: DateTime.utc(2027, 3, 2, 2),
          idempotencyKey: key,
        );

        await expectLater(
          call,
          throwsA(
            isA<DioException>().having(
              (e) => (e.error! as ApiProblem).slug,
              'slug',
              'slot-unavailable',
            ),
          ),
        );
        final sent = backend.requests.single;
        expect(sent.headers['Idempotency-Key'], key);
        expect((sent.body! as Map)['starts_at'], '2027-03-02T02:00:00.000Z');
      },
    );

    test('parses appointments with the professional name', () async {
      backend.on(
        'GET',
        '/api/v1/appointments',
        (_) => FakeResponse(200, {
          'data': [Fixtures.appointment()],
        }),
      );

      final list = await BookingApi(dio).list(AppointmentFilter.upcoming);

      expect(backend.requests.single.query['status'], 'upcoming');
      expect(list.single.professionalName, startsWith('Rina'));
      expect(list.single.status, AppointmentStatus.held);
      expect(list.single.status.clientCancellable, isTrue);
    });
  });

  group('ProApi', () {
    test('returns null when the account has not applied yet', () async {
      backend.on(
        'GET',
        '/api/v1/pro/application',
        (_) => FakeResponse.problem(404, 'not-a-professional'),
      );

      expect(await ProApi(dio).application(), isNull);
    });

    test('parses the application with masked credential numbers', () async {
      backend.on(
        'GET',
        '/api/v1/pro/application',
        (_) => FakeResponse(200, {
          'data': Fixtures.application(
            status: 'rejected',
            credentials: [Fixtures.licence()],
            rejectionReason: 'Nama tidak sesuai.',
          ),
        }),
      );

      final app = (await ProApi(dio).application())!;

      expect(app.status.isEditable, isTrue);
      expect(app.rejectionReason, 'Nama tidak sesuai.');
      expect(app.credentials.single.maskedNumber, endsWith('8821'));
      expect(app.hasValidLicence, isTrue);
    });
  });

  test('idempotency keys are random UUID v4', () {
    final a = newIdempotencyKey();
    expect(
      a,
      matches(
        RegExp(
          r'^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$',
        ),
      ),
    );
    expect(newIdempotencyKey(), isNot(a));
  });
}
