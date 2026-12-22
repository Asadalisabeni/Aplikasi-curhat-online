import '../json.dart';

/// Consultation methods (backend `ConsultationMethod`).
enum ConsultationMethod {
  chat,
  voice,
  video;

  static ConsultationMethod parse(String v) =>
      values.firstWhere((m) => m.name == v);
}

/// Money in ISO 4217 minor units (IDR has 2 decimals: Rp150.000 = 15000000).
class Money {
  const Money(this.minor, this.currency);

  final int minor;
  final String currency;

  @override
  bool operator ==(Object other) =>
      other is Money && other.minor == minor && other.currency == currency;

  @override
  int get hashCode => Object.hash(minor, currency);
}

class CodeName {
  const CodeName(this.code, this.name);

  factory CodeName.fromJson(Json j) =>
      CodeName(j['code'] as String, j['name'] as String);

  final String code;
  final String name;
}

class Offering {
  const Offering({
    required this.id,
    required this.method,
    required this.durationMin,
    required this.price,
  });

  factory Offering.fromJson(Json j) => Offering(
    id: j['id'] as String,
    method: ConsultationMethod.parse(j['method'] as String),
    durationMin: j['duration_min'] as int,
    price: Money(j['price_minor'] as int, j['currency'] as String),
  );

  final String id;
  final ConsultationMethod method;
  final int durationMin;
  final Money price;
}

/// Public profile of a verified professional. Never carries account ids or credentials.
class ProfessionalProfile {
  const ProfessionalProfile({
    required this.id,
    required this.publicName,
    required this.category,
    required this.bio,
    required this.yearsExperience,
    required this.languages,
    required this.specializations,
    required this.offerings,
  });

  factory ProfessionalProfile.fromJson(Json j) => ProfessionalProfile(
    id: j['id'] as String,
    publicName: j['public_name'] as String,
    category: CodeName.fromJson(j['category'] as Json),
    bio: j['bio'] as String?,
    yearsExperience: j['years_experience'] as int,
    languages: stringList(j['languages']),
    specializations: (j['specializations'] as List<dynamic>)
        .cast<Json>()
        .map(CodeName.fromJson)
        .toList(),
    offerings: (j['offerings'] as List<dynamic>)
        .cast<Json>()
        .map(Offering.fromJson)
        .toList(),
  );

  final String id;
  final String publicName;
  final CodeName category;
  final String? bio;
  final int yearsExperience;
  final List<String> languages;
  final List<CodeName> specializations;
  final List<Offering> offerings;

  /// Cheapest active offering, for list cards.
  Money? get fromPrice => offerings.isEmpty
      ? null
      : offerings
            .map((o) => o.price)
            .reduce((a, b) => a.minor <= b.minor ? a : b);
}

enum DiscoverySort { recommended, priceAsc, priceDesc, experience }

class ProfessionalQuery {
  const ProfessionalQuery({
    this.text,
    this.category,
    this.specialization,
    this.method,
    this.language,
    this.maxPriceMinor,
    this.sort = DiscoverySort.recommended,
  });

  final String? text;
  final String? category;
  final String? specialization;
  final ConsultationMethod? method;
  final String? language;
  final int? maxPriceMinor;
  final DiscoverySort sort;

  ProfessionalQuery copyWith({
    String? Function()? text,
    String? Function()? category,
    String? Function()? specialization,
    ConsultationMethod? Function()? method,
    String? Function()? language,
    int? Function()? maxPriceMinor,
    DiscoverySort? sort,
  }) => ProfessionalQuery(
    text: text != null ? text() : this.text,
    category: category != null ? category() : this.category,
    specialization: specialization != null
        ? specialization()
        : this.specialization,
    method: method != null ? method() : this.method,
    language: language != null ? language() : this.language,
    maxPriceMinor: maxPriceMinor != null ? maxPriceMinor() : this.maxPriceMinor,
    sort: sort ?? this.sort,
  );

  Map<String, dynamic> toQuery({required int page, int perPage = 20}) => {
    if (text != null && text!.trim().length >= 2) 'q': text!.trim(),
    'category': ?category,
    'specialization': ?specialization,
    'method': ?method?.name,
    'language': ?language,
    'max_price': ?maxPriceMinor,
    'sort': switch (sort) {
      DiscoverySort.recommended => 'recommended',
      DiscoverySort.priceAsc => 'price_asc',
      DiscoverySort.priceDesc => 'price_desc',
      DiscoverySort.experience => 'experience',
    },
    'page': page,
    'per_page': perPage,
  };
}

class ResultPage<T> {
  const ResultPage(this.items, {required this.page, required this.hasMore});

  final List<T> items;
  final int page;
  final bool hasMore;
}

/// Bookable start times for one offering, in UTC.
class Availability {
  const Availability({
    required this.timezone,
    required this.durationMin,
    required this.slots,
  });

  factory Availability.fromJson(Json j) => Availability(
    timezone: j['timezone'] as String?,
    durationMin: j['duration_min'] as int?,
    slots: stringList(j['slots']).map(DateTime.parse).toList(),
  );

  /// Professional's time zone; null when the offering cannot be booked.
  final String? timezone;
  final int? durationMin;
  final List<DateTime> slots;
}

enum AppointmentStatus {
  held,
  pendingPayment,
  confirmed,
  inProgress,
  completed,
  cancelled,
  expired,
  noShow;

  static AppointmentStatus parse(String v) => switch (v) {
    'held' => held,
    'pending_payment' => pendingPayment,
    'confirmed' => confirmed,
    'in_progress' => inProgress,
    'completed' => completed,
    'cancelled' => cancelled,
    'expired' => expired,
    'no_show' => noShow,
    _ => throw FormatException('Unknown appointment status: $v'),
  };

  /// Clients may cancel only before payment (paid cancellations need refunds, Phase 6).
  bool get clientCancellable => this == held || this == pendingPayment;
}

class Appointment {
  const Appointment({
    required this.id,
    required this.professionalId,
    required this.professionalName,
    required this.method,
    required this.durationMin,
    required this.price,
    required this.startsAt,
    required this.endsAt,
    required this.status,
    this.holdExpiresAt,
  });

  factory Appointment.fromJson(Json j) => Appointment(
    id: j['id'] as String,
    professionalId: j['professional_id'] as String,
    professionalName: j['professional_name'] as String?,
    method: ConsultationMethod.parse(j['method'] as String),
    durationMin: j['duration_min'] as int,
    price: Money(j['price_minor'] as int, j['currency'] as String),
    startsAt: DateTime.parse(j['starts_at'] as String),
    endsAt: DateTime.parse(j['ends_at'] as String),
    status: AppointmentStatus.parse(j['status'] as String),
    holdExpiresAt: dateOrNull(j['hold_expires_at']),
  );

  final String id;
  final String professionalId;
  final String? professionalName;
  final ConsultationMethod method;
  final int durationMin;
  final Money price;
  final DateTime startsAt;
  final DateTime endsAt;
  final AppointmentStatus status;
  final DateTime? holdExpiresAt;
}

enum AppointmentFilter { upcoming, past, cancelled }
