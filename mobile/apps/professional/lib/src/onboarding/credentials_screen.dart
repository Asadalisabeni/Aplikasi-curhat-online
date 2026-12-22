import 'package:api_client/api_client.dart';
import 'package:app_core/app_core.dart';
import 'package:design_system/design_system.dart';
import 'package:material_ui/material_ui.dart';

import 'document_source.dart';

String credentialTypeLabel(CredentialType t) => switch (t) {
  CredentialType.practiceLicense => 'Izin praktik (SIPP/SIPK)',
  CredentialType.professionalCertificate => 'Sertifikat profesi',
  CredentialType.degree => 'Ijazah',
};

class CredentialsScreen extends StatefulWidget {
  const CredentialsScreen({
    super.key,
    required this.services,
    required this.documents,
    required this.editable,
  });

  final AppServices services;
  final DocumentSource documents;
  final bool editable;

  @override
  State<CredentialsScreen> createState() => _CredentialsScreenState();
}

class _CredentialsScreenState extends State<CredentialsScreen> {
  ViewState<List<Credential>> _state = const Loading();

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _state = const Loading());
    try {
      final app = await widget.services.pro.application();
      final items = app?.credentials ?? const <Credential>[];
      if (mounted) {
        setState(() => _state = items.isEmpty ? const Empty() : Content(items));
      }
    } on Exception catch (e) {
      if (mounted) setState(() => _state = stateForError(e));
    }
  }

  Future<void> _remove(Credential c) async {
    try {
      await widget.services.pro.removeCredential(c.id);
      await _load();
    } on Exception catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(messageFor(e))));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Dokumen')),
      floatingActionButton: widget.editable
          ? FloatingActionButton.extended(
              icon: const Icon(Icons.upload_file),
              label: const Text('Tambah dokumen'),
              onPressed: () async {
                final added = await Navigator.of(context).push<bool>(
                  MaterialPageRoute(
                    builder: (_) => AddCredentialScreen(
                      services: widget.services,
                      documents: widget.documents,
                    ),
                  ),
                );
                if (added ?? false) await _load();
              },
            )
          : null,
      body: AsyncStateView<List<Credential>>(
        state: _state,
        emptyMessage:
            'Unggah izin praktik yang masih berlaku agar pendaftaran dapat diverifikasi.',
        offlineMessage: 'Anda sedang offline',
        retryLabel: 'Coba lagi',
        onRetry: _load,
        builder: (context, items) => ListView(
          padding: const EdgeInsets.all(AppSpacing.md),
          children: [
            for (final c in items)
              Card(
                child: ListTile(
                  title: Text(credentialTypeLabel(c.type)),
                  subtitle: Text(
                    '${c.issuer} · ${c.maskedNumber}'
                    '${c.expiresOn == null ? '' : '\nBerlaku sampai ${Fmt.date(c.expiresOn!)}'}'
                    '\n${switch (c.status) {
                      CredentialStatus.pending => 'Menunggu pemeriksaan',
                      CredentialStatus.valid => 'Sah',
                      CredentialStatus.rejected => 'Ditolak',
                    }}',
                  ),
                  isThreeLine: true,
                  trailing: widget.editable
                      ? IconButton(
                          tooltip: 'Hapus dokumen',
                          icon: const Icon(Icons.delete_outline),
                          onPressed: () => _remove(c),
                        )
                      : null,
                ),
              ),
            const SizedBox(height: AppSpacing.md),
            Text(
              'Nomor dan berkas dokumen disimpan terenkripsi dan hanya dibuka oleh petugas verifikasi.',
              style: Theme.of(context).textTheme.bodySmall,
            ),
          ],
        ),
      ),
    );
  }
}

class AddCredentialScreen extends StatefulWidget {
  const AddCredentialScreen({
    super.key,
    required this.services,
    required this.documents,
  });

  final AppServices services;
  final DocumentSource documents;

  @override
  State<AddCredentialScreen> createState() => _AddCredentialScreenState();
}

class _AddCredentialScreenState extends State<AddCredentialScreen> {
  final _form = GlobalKey<FormState>();
  final _number = TextEditingController();
  final _issuer = TextEditingController();
  CredentialType _type = CredentialType.practiceLicense;
  DateTime? _expires;
  PickedDocument? _file;
  Map<String, List<String>> _errors = const {};
  bool _busy = false;

  @override
  void dispose() {
    _number.dispose();
    _issuer.dispose();
    super.dispose();
  }

  Future<void> _pickExpiry() async {
    final now = DateTime.now();
    final d = await showDatePicker(
      context: context,
      initialDate: _expires ?? DateTime(now.year + 1, now.month, now.day),
      firstDate: now.add(const Duration(days: 1)),
      lastDate: DateTime(now.year + 15),
      helpText: 'Berlaku sampai',
    );
    if (d != null) setState(() => _expires = d);
  }

  Future<void> _save() async {
    final valid = _form.currentState!.validate();
    final needsExpiry =
        _type == CredentialType.practiceLicense && _expires == null;
    setState(
      () => _errors = {
        if (needsExpiry) 'expires_on': ['Isi tanggal berlaku izin praktik'],
        if (_file == null) 'file': ['Pilih foto atau pindaian dokumen'],
      },
    );
    if (!valid || _errors.isNotEmpty) return;

    setState(() => _busy = true);
    try {
      await widget.services.pro.addCredential(
        CredentialUpload(
          type: _type,
          number: _number.text.trim(),
          issuer: _issuer.text.trim(),
          expiresOn: _expires,
          bytes: _file!.bytes,
          filename: _file!.filename,
        ),
      );
      if (mounted) Navigator.of(context).pop(true);
    } on Exception catch (e) {
      if (!mounted) return;
      setState(() => _errors = fieldErrorsOf(e));
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(SnackBar(content: Text(messageFor(e))));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final errorStyle = TextStyle(color: Theme.of(context).colorScheme.error);
    return Scaffold(
      appBar: AppBar(title: const Text('Tambah dokumen')),
      body: Form(
        key: _form,
        child: ListView(
          padding: const EdgeInsets.all(AppSpacing.lg),
          children: [
            DropdownButtonFormField<CredentialType>(
              initialValue: _type,
              decoration: const InputDecoration(labelText: 'Jenis dokumen'),
              items: [
                for (final t in CredentialType.values)
                  DropdownMenuItem(
                    value: t,
                    child: Text(credentialTypeLabel(t)),
                  ),
              ],
              onChanged: (t) => setState(() => _type = t!),
            ),
            const SizedBox(height: AppSpacing.md),
            TextFormField(
              controller: _number,
              decoration: InputDecoration(
                labelText: 'Nomor dokumen',
                errorText: _errors['number']?.first,
              ),
              validator: (v) =>
                  (v ?? '').trim().length < 3 ? 'Isi nomor dokumen' : null,
            ),
            const SizedBox(height: AppSpacing.md),
            TextFormField(
              controller: _issuer,
              decoration: InputDecoration(
                labelText: 'Penerbit',
                hintText: 'mis. Dinas Kesehatan Kota Bandung',
                errorText: _errors['issuer']?.first,
              ),
              validator: (v) =>
                  (v ?? '').trim().length < 2 ? 'Isi penerbit dokumen' : null,
            ),
            const SizedBox(height: AppSpacing.md),
            ListTile(
              contentPadding: EdgeInsets.zero,
              title: const Text('Berlaku sampai'),
              subtitle: Text(
                _expires == null ? 'Belum diisi' : Fmt.date(_expires!),
              ),
              trailing: const Icon(Icons.calendar_month),
              onTap: _pickExpiry,
            ),
            if (_errors['expires_on'] != null)
              Text(_errors['expires_on']!.first, style: errorStyle),
            ListTile(
              contentPadding: EdgeInsets.zero,
              title: const Text('Foto atau pindaian dokumen'),
              subtitle: Text(_file?.filename ?? 'JPG atau PNG, maks. 5 MB'),
              trailing: const Icon(Icons.photo_library_outlined),
              onTap: () async {
                final f = await widget.documents.pick();
                if (f != null) setState(() => _file = f);
              },
            ),
            if (_errors['file'] != null)
              Text(_errors['file']!.first, style: errorStyle),
            const SizedBox(height: AppSpacing.lg),
            FilledButton(
              onPressed: _busy ? null : _save,
              child: const Text('Unggah'),
            ),
          ],
        ),
      ),
    );
  }
}
