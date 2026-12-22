import '../json.dart';
import '../marketplace/models.dart';

/// Backend `VerificationStatus`.
enum VerificationStatus {
  draft,
  submitted,
  verified,
  rejected,
  suspended;

  static VerificationStatus parse(String v) =>
      values.firstWhere((s) => s.name == v);

  /// The applicant may still change profile, documents and services.
  bool get isEditable => this == draft || this == rejected;
}

enum CredentialType {
  practiceLicense('practice_license'),
  professionalCertificate('professional_certificate'),
  degree('degree');

  const CredentialType(this.wire);
  final String wire;

  static CredentialType parse(String v) =>
      values.firstWhere((t) => t.wire == v);
}

enum CredentialStatus { pending, valid, rejected }

class Credential {
  const Credential({
    required this.id,
    required this.type,
    required this.maskedNumber,
    required this.issuer,
    required this.status,
    this.issuedOn,
    this.expiresOn,
  });

  factory Credential.fromJson(Json j) => Credential(
    id: j['id'] as String,
    type: CredentialType.parse(j['type'] as String),
    maskedNumber: j['number'] as String,
    issuer: j['issuer'] as String,
    status: CredentialStatus.values.byName(j['status'] as String),
    issuedOn: dateOrNull(j['issued_on']),
    expiresOn: dateOrNull(j['expires_on']),
  );

  final String id;
  final CredentialType type;

  /// Only the last characters are ever sent back to the app.
  final String maskedNumber;
  final String issuer;
  final CredentialStatus status;
  final DateTime? issuedOn;
  final DateTime? expiresOn;
}

/// The professional's own application (`GET /pro/application`).
class Application {
  const Application({
    required this.id,
    required this.status,
    required this.category,
    required this.publicName,
    required this.bio,
    required this.yearsExperience,
    required this.languages,
    required this.timezone,
    required this.specializations,
    required this.acceptingBookings,
    required this.credentials,
    required this.offerings,
    this.rejectionReason,
  });

  factory Application.fromJson(Json j) => Application(
    id: j['id'] as String,
    status: VerificationStatus.parse(j['status'] as String),
    category: j['category'] as String,
    publicName: j['public_name'] as String,
    bio: j['bio'] as String?,
    yearsExperience: j['years_experience'] as int,
    languages: stringList(j['languages']),
    timezone: j['timezone'] as String,
    specializations: stringList(j['specializations']),
    acceptingBookings: j['accepting_bookings'] as bool,
    rejectionReason: j['rejection_reason'] as String?,
    credentials: (j['credentials'] as List<dynamic>)
        .cast<Json>()
        .map(Credential.fromJson)
        .toList(),
    offerings: (j['offerings'] as List<dynamic>)
        .cast<Json>()
        .map(Offering.fromJson)
        .toList(),
  );

  final String id;
  final VerificationStatus status;
  final String category;
  final String publicName;
  final String? bio;
  final int yearsExperience;
  final List<String> languages;
  final String timezone;
  final List<String> specializations;
  final bool acceptingBookings;
  final String? rejectionReason;
  final List<Credential> credentials;
  final List<Offering> offerings;

  bool get hasValidLicence => credentials.any(
    (c) =>
        c.type == CredentialType.practiceLicense &&
        c.status != CredentialStatus.rejected &&
        (c.expiresOn == null || c.expiresOn!.isAfter(DateTime.now())),
  );
}

class ApplicationDraft {
  const ApplicationDraft({
    required this.category,
    required this.publicName,
    required this.bio,
    required this.yearsExperience,
    required this.languages,
    required this.specializations,
    this.timezone,
  });

  final String category;
  final String publicName;
  final String? bio;
  final int yearsExperience;
  final List<String> languages;
  final List<String> specializations;
  final String? timezone;

  Json toJson() => {
    'category': category,
    'public_name': publicName,
    'bio': bio,
    'years_experience': yearsExperience,
    'languages': languages,
    'specializations': specializations,
    'timezone': ?timezone,
  };
}

class CredentialUpload {
  const CredentialUpload({
    required this.type,
    required this.number,
    required this.issuer,
    required this.bytes,
    required this.filename,
    this.issuedOn,
    this.expiresOn,
  });

  final CredentialType type;
  final String number;
  final String issuer;
  final List<int> bytes;
  final String filename;
  final DateTime? issuedOn;
  final DateTime? expiresOn;
}

class OfferingDraft {
  const OfferingDraft({
    required this.method,
    required this.durationMin,
    required this.priceMinor,
  });

  final ConsultationMethod method;
  final int durationMin;
  final int priceMinor;

  Json toJson() => {
    'method': method.name,
    'duration_min': durationMin,
    'price_minor': priceMinor,
  };
}

/// Weekly working hours in the professional's time zone. [weekday] is ISO (1 = Monday).
class AvailabilityRule {
  const AvailabilityRule({
    required this.weekday,
    required this.start,
    required this.end,
  });

  factory AvailabilityRule.fromJson(Json j) => AvailabilityRule(
    weekday: j['weekday'] as int,
    start: j['start'] as String,
    end: j['end'] as String,
  );

  final int weekday;

  /// "HH:mm" on a 15-minute grid.
  final String start;
  final String end;

  Json toJson() => {'weekday': weekday, 'start': start, 'end': end};
}

class WeeklySchedule {
  const WeeklySchedule({required this.timezone, required this.rules});

  final String timezone;
  final List<AvailabilityRule> rules;
}

class BlockedPeriod {
  const BlockedPeriod({
    required this.id,
    required this.startsAt,
    required this.endsAt,
    this.reason,
  });

  factory BlockedPeriod.fromJson(Json j) => BlockedPeriod(
    id: j['id'] as String,
    startsAt: DateTime.parse(j['starts_at'] as String),
    endsAt: DateTime.parse(j['ends_at'] as String),
    reason: j['reason'] as String?,
  );

  final String id;
  final DateTime startsAt;
  final DateTime endsAt;
  final String? reason;
}

/// An upcoming session on the professional's schedule (client identity arrives in Phase 5).
class ScheduledSession {
  const ScheduledSession({
    required this.id,
    required this.method,
    required this.durationMin,
    required this.startsAt,
    required this.status,
  });

  factory ScheduledSession.fromJson(Json j) => ScheduledSession(
    id: j['id'] as String,
    method: ConsultationMethod.parse(j['method'] as String),
    durationMin: j['duration_min'] as int,
    startsAt: DateTime.parse(j['starts_at'] as String),
    status: AppointmentStatus.parse(j['status'] as String),
  );

  final String id;
  final ConsultationMethod method;
  final int durationMin;
  final DateTime startsAt;
  final AppointmentStatus status;
}
