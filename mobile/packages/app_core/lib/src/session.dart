import 'package:api_client/api_client.dart';
import 'package:material_ui/material_ui.dart';

/// Who is signed in. Screens listen to this to switch between public and signed-in views.
class Session extends ChangeNotifier {
  Session(this._auth);

  final AuthApi _auth;

  SignedInUser? _user;
  bool _restoring = true;

  SignedInUser? get user => _user;
  bool get isSignedIn => _user != null;

  /// True until [restore] finishes, so apps can show a splash instead of flashing sign-in.
  bool get isRestoring => _restoring;

  bool hasRole(String role) => _user?.roles.contains(role) ?? false;

  /// Resumes a stored session. Network errors keep the user signed out rather than crashing.
  Future<void> restore() async {
    try {
      _user = await _auth.me();
    } on Exception {
      _user = null;
    } finally {
      _restoring = false;
      notifyListeners();
    }
  }

  Future<void> signIn(
    String email,
    String password, {
    required String deviceName,
  }) async {
    _user = await _auth.login(
      email: email,
      password: password,
      deviceName: deviceName,
    );
    notifyListeners();
  }

  Future<void> sendPhoneCode(String phoneE164) =>
      _auth.sendPhoneCode(phoneE164);

  Future<void> verifyPhone(String phoneE164, String code) async {
    _user = await _auth.verifyPhone(phoneE164, code);
    notifyListeners();
  }

  Future<void> signOut() async {
    await _auth.logout();
    expired();
  }

  /// Called when the refresh token is rejected: forget the user locally.
  void expired() {
    _user = null;
    notifyListeners();
  }
}
