/// JSON shaped exactly like the backend resources (backend/app/Modules/*/Http/Resources).
abstract final class Fixtures {
  static Map<String, dynamic> offering({
    String id = 'off-video-60',
    String method = 'video',
    int duration = 60,
    int price = 25000000,
  }) => {
    'id': id,
    'method': method,
    'duration_min': duration,
    'price_minor': price,
    'currency': 'IDR',
  };

  static Map<String, dynamic> professional({
    String id = 'pro-1',
    String name = 'Rina Pratama, M.Psi., Psikolog',
    String category = 'psychologist',
    List<Map<String, dynamic>>? offerings,
  }) => {
    'id': id,
    'public_name': name,
    'category': {
      'code': category,
      'name': category == 'psychologist' ? 'Psikolog' : 'Konselor',
    },
    'bio': 'Pendampingan kecemasan dan stres kerja.',
    'years_experience': 8,
    'languages': ['id', 'en'],
    'specializations': [
      {'code': 'anxiety', 'name': 'Kecemasan'},
    ],
    'offerings': offerings ?? [offering()],
    'verified': true,
  };

  static Map<String, dynamic> page(
    List<Map<String, dynamic>> items, {
    int page = 1,
    int lastPage = 1,
  }) => {
    'data': items,
    'meta': {'current_page': page, 'last_page': lastPage},
  };

  static Map<String, dynamic> appointment({
    String id = 'apt-1',
    String status = 'held',
    String startsAt = '2027-03-02T02:00:00+00:00',
    String? holdExpiresAt = '2027-03-01T00:10:00+00:00',
  }) => {
    'id': id,
    'professional_id': 'pro-1',
    'professional_name': 'Rina Pratama, M.Psi., Psikolog',
    'offering_id': 'off-video-60',
    'type': 'scheduled',
    'method': 'video',
    'duration_min': 60,
    'price_minor': 25000000,
    'currency': 'IDR',
    'starts_at': startsAt,
    'ends_at': '2027-03-02T03:00:00+00:00',
    'status': status,
    'hold_expires_at': holdExpiresAt,
    'cancelled_at': null,
  };

  static Map<String, dynamic> application({
    String status = 'draft',
    bool accepting = false,
    List<Map<String, dynamic>> credentials = const [],
    List<Map<String, dynamic>>? offerings,
    String? rejectionReason,
  }) => {
    'id': 'pro-1',
    'status': status,
    'category': 'psychologist',
    'public_name': 'Rina Pratama, M.Psi., Psikolog',
    'bio': 'Pendampingan kecemasan.',
    'years_experience': 8,
    'languages': ['id'],
    'timezone': 'Asia/Jakarta',
    'specializations': ['anxiety'],
    'accepting_bookings': accepting,
    'submitted_at': null,
    'verified_at': null,
    'rejection_reason': rejectionReason,
    'credentials': credentials,
    'offerings': offerings ?? [offering()],
  };

  static Map<String, dynamic> licence({String status = 'pending'}) => {
    'id': 'cred-1',
    'type': 'practice_license',
    'number': '••••••8821',
    'issuer': 'HIMPSI',
    'issued_on': '2024-01-10',
    'expires_on': '2029-01-10',
    'status': status,
    'file_mime': 'image/jpeg',
    'file_size': 120000,
  };

  static Map<String, dynamic> user({List<String> roles = const ['client']}) => {
    'id': 'user-1',
    'email': 'rina@example.test',
    'email_verified': true,
    'phone_verified': true,
    'status': 'active',
    'country_code': 'ID',
    'locale': 'id',
    'timezone': 'Asia/Jakarta',
    'display_name': 'Rina',
    'pseudonym': null,
    'roles': roles,
  };

  static Map<String, dynamic> loginResponse({
    List<String> roles = const ['client'],
  }) => {
    'data': {
      'user': user(roles: roles),
      'tokens': {
        'access_token': 'access-1',
        'refresh_token': 'refresh-1',
        'expires_in': 900,
      },
    },
  };
}
