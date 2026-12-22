import 'package:api_client/api_client.dart';

/// Indonesian formatting without locale data files: the MVP is Indonesia only (DL-001).
/// Times are shown in the device's time zone.
abstract final class Fmt {
  static const _days = [
    'Senin',
    'Selasa',
    'Rabu',
    'Kamis',
    'Jumat',
    'Sabtu',
    'Minggu',
  ];
  static const _shortDays = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
  static const _months = [
    'Januari',
    'Februari',
    'Maret',
    'April',
    'Mei',
    'Juni',
    'Juli',
    'Agustus',
    'September',
    'Oktober',
    'November',
    'Desember',
  ];

  /// "Rp250.000" (IDR minor units have 2 decimals; cents are dropped when zero).
  static String money(Money m) {
    if (m.currency != 'IDR') {
      return '${m.currency} ${(m.minor / 100).toStringAsFixed(2)}';
    }
    final rupiah = m.minor ~/ 100;
    final digits = rupiah.toString();
    final buf = StringBuffer();
    for (var i = 0; i < digits.length; i++) {
      if (i > 0 && (digits.length - i) % 3 == 0) buf.write('.');
      buf.write(digits[i]);
    }
    final cents = m.minor % 100;
    return cents == 0 ? 'Rp$buf' : 'Rp$buf,${cents.toString().padLeft(2, '0')}';
  }

  /// Parses user input like "250.000" or "250000" (whole rupiah) into minor units.
  static int? rupiahToMinor(String input) {
    final digits = input.replaceAll(RegExp(r'[^0-9]'), '');
    if (digits.isEmpty) return null;
    return int.parse(digits) * 100;
  }

  static String time(DateTime t) {
    final l = t.toLocal();
    return '${_pad(l.hour)}.${_pad(l.minute)}';
  }

  /// "Selasa, 2 Maret 2027"
  static String date(DateTime t) {
    final l = t.toLocal();
    return '${_days[l.weekday - 1]}, ${l.day} ${_months[l.month - 1]} ${l.year}';
  }

  /// "Sel 2"
  static String shortDay(DateTime t) {
    final l = t.toLocal();
    return '${_shortDays[l.weekday - 1]} ${l.day}';
  }

  static String dateTime(DateTime t) => '${date(t)}, ${time(t)}';

  static String weekday(int isoWeekday) => _days[isoWeekday - 1];

  static String method(ConsultationMethod m) => switch (m) {
    ConsultationMethod.chat => 'Chat',
    ConsultationMethod.voice => 'Panggilan suara',
    ConsultationMethod.video => 'Video',
  };

  static String duration(int minutes) => '$minutes menit';

  static String _pad(int v) => v.toString().padLeft(2, '0');
}
