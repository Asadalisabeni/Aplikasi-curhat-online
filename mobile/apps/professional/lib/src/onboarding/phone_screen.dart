import 'package:app_core/app_core.dart';
import 'package:design_system/design_system.dart';
import 'package:material_ui/material_ui.dart';

/// Verifies the phone number by SMS code. Required before applying as a professional.
class PhoneScreen extends StatefulWidget {
  const PhoneScreen({super.key, required this.session});

  final Session session;

  @override
  State<PhoneScreen> createState() => _PhoneScreenState();
}

class _PhoneScreenState extends State<PhoneScreen> {
  final _phone = TextEditingController();
  final _code = TextEditingController();
  bool _sent = false;
  bool _busy = false;
  String? _error;

  /// "0812..." or "812..." → "+62812..." (MVP is Indonesia only, DL-001).
  String get _e164 {
    final d = _phone.text.replaceAll(RegExp(r'[^0-9+]'), '');
    if (d.startsWith('+')) return d;
    if (d.startsWith('62')) return '+$d';
    return '+62${d.startsWith('0') ? d.substring(1) : d}';
  }

  @override
  void dispose() {
    _phone.dispose();
    _code.dispose();
    super.dispose();
  }

  Future<void> _do(Future<void> Function() action) async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await action();
    } on Exception catch (e) {
      if (mounted) setState(() => _error = messageFor(e));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _submit() => _do(() async {
    if (!_sent) {
      await widget.session.sendPhoneCode(_e164);
      if (mounted) setState(() => _sent = true);
    } else {
      await widget.session.verifyPhone(_e164, _code.text.trim());
      if (mounted) Navigator.of(context).pop();
    }
  });

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Verifikasi telepon')),
      body: ListView(
        padding: const EdgeInsets.all(AppSpacing.lg),
        children: [
          TextField(
            controller: _phone,
            enabled: !_sent,
            keyboardType: TextInputType.phone,
            autofillHints: const [AutofillHints.telephoneNumber],
            decoration: const InputDecoration(
              labelText: 'Nomor ponsel',
              hintText: '0812 3456 7890',
            ),
          ),
          if (_sent) ...[
            const SizedBox(height: AppSpacing.md),
            TextField(
              controller: _code,
              keyboardType: TextInputType.number,
              maxLength: 6,
              autofillHints: const [AutofillHints.oneTimeCode],
              decoration: const InputDecoration(
                labelText: 'Kode 6 digit dari SMS',
              ),
            ),
          ],
          if (_error != null)
            Semantics(
              liveRegion: true,
              child: Text(
                _error!,
                style: TextStyle(color: Theme.of(context).colorScheme.error),
              ),
            ),
          const SizedBox(height: AppSpacing.lg),
          FilledButton(
            onPressed: _busy ? null : _submit,
            child: Text(_sent ? 'Verifikasi' : 'Kirim kode'),
          ),
          if (_sent)
            TextButton(
              onPressed: _busy ? null : () => setState(() => _sent = false),
              child: const Text('Ganti nomor'),
            ),
        ],
      ),
    );
  }
}
