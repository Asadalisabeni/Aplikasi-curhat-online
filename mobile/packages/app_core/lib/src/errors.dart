import 'package:api_client/api_client.dart';
import 'package:design_system/design_system.dart';
import 'package:dio/dio.dart';

/// The backend's problem, if the error carries one.
ApiProblem? problemOf(Object error) =>
    error is DioException && error.error is ApiProblem
    ? error.error! as ApiProblem
    : null;

bool isOffline(Object error) =>
    error is DioException &&
    (error.type == DioExceptionType.connectionError ||
        error.type == DioExceptionType.connectionTimeout);

/// A message safe to show the user. Backend problems are already localised (Accept-Language);
/// anything else gets a generic text so stack traces and URLs never reach the screen.
String messageFor(Object error) {
  if (isOffline(error)) {
    return 'Tidak ada koneksi internet. Periksa jaringan lalu coba lagi.';
  }
  final p = problemOf(error);
  if (p != null) return p.detail ?? p.title;
  return 'Terjadi kesalahan. Silakan coba lagi.';
}

/// Field errors from a 422 problem, keyed by the backend field name (e.g. `offerings.0.price_minor`).
Map<String, List<String>> fieldErrorsOf(Object error) =>
    problemOf(error)?.errors ?? const {};

ViewState<T> stateForError<T>(Object error) =>
    isOffline(error) ? Offline<T>() : Failure<T>(messageFor(error));
