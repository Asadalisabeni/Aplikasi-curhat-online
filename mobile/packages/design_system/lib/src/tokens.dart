import 'package:flutter/painting.dart';

/// Design tokens (working palette "Teduh", docs/05-design/uiux-and-branding.md §3).
/// Contrast ratios were computed with the WCAG formula; final palette follows the chosen brand (D-15).
abstract final class AppColors {
  static const primary = Color(0xFF2F6F6A); // 5.83:1 on white
  static const primaryContainer = Color(0xFF9FC9C1); // 8.12:1 with onSurface
  static const surface = Color(0xFFF7F5F0);
  static const onSurface = Color(0xFF1F2A2E); // 13.49:1 on surface
  static const onSurfaceMuted = Color(0xFF5B6B70); // 5.10:1 on surface
  static const accent = Color(0xFFA8562F); // 5.20:1 on white
  static const danger = Color(0xFFA23B3B); // 6.51:1 on white
}

abstract final class AppSpacing {
  static const xs = 4.0;
  static const sm = 8.0;
  static const md = 16.0;
  static const lg = 24.0;
  static const xl = 32.0;
  static const xxl = 48.0;
}

abstract final class AppRadius {
  static const card = 12.0;
  static const sheet = 20.0;
}

/// Minimum touch target (exceeds WCAG 2.2 SC 2.5.8).
const double kMinTouchTarget = 48;
