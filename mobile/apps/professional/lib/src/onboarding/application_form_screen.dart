import 'package:api_client/api_client.dart';
import 'package:app_core/app_core.dart';
import 'package:design_system/design_system.dart';
import 'package:material_ui/material_ui.dart';

/// Creates or edits the professional profile (`POST`/`PATCH /pro/application`).
class ApplicationFormScreen extends StatefulWidget {
  const ApplicationFormScreen({
    super.key,
    required this.services,
    this.existing,
  });

  final AppServices services;
  final Application? existing;

  @override
  State<ApplicationFormScreen> createState() => _ApplicationFormScreenState();
}

class _ApplicationFormScreenState extends State<ApplicationFormScreen> {
  static const _languages = {
    'id': 'Indonesia',
    'en': 'Inggris',
    'jv': 'Jawa',
    'su': 'Sunda',
    'ms': 'Melayu',
    'zh': 'Mandarin',
    'ar': 'Arab',
  };

  final _form = GlobalKey<FormState>();
  late final _name = TextEditingController(text: widget.existing?.publicName);
  late final _bio = TextEditingController(text: widget.existing?.bio);
  late final _years = TextEditingController(
    text: widget.existing?.yearsExperience.toString(),
  );
  late String? _category = widget.existing?.category;
  late final Set<String> _langs = {...?widget.existing?.languages};
  late final Set<String> _specs = {...?widget.existing?.specializations};

  ViewState<(List<CodeName>, List<CodeName>)> _refs = const Loading();
  Map<String, List<String>> _fieldErrors = const {};
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    if (_langs.isEmpty) _langs.add('id');
    _loadRefs();
  }

  @override
  void dispose() {
    _name.dispose();
    _bio.dispose();
    _years.dispose();
    super.dispose();
  }

  Future<void> _loadRefs() async {
    setState(() => _refs = const Loading());
    try {
      final d = widget.services.discovery;
      final refs = (await d.categories(), await d.specializations());
      if (mounted) setState(() => _refs = Content(refs));
    } on Exception catch (e) {
      if (mounted) setState(() => _refs = stateForError(e));
    }
  }

  String? _err(String field) => _fieldErrors[field]?.first;

  Future<void> _save() async {
    if (!_form.currentState!.validate()) return;
    if (_specs.isEmpty || _langs.isEmpty) {
      setState(
        () => _fieldErrors = {
          if (_specs.isEmpty) 'specializations': ['Pilih minimal satu bidang'],
          if (_langs.isEmpty) 'languages': ['Pilih minimal satu bahasa'],
        },
      );
      return;
    }
    final draft = ApplicationDraft(
      category: _category!,
      publicName: _name.text.trim(),
      bio: _bio.text.trim().isEmpty ? null : _bio.text.trim(),
      yearsExperience: int.parse(_years.text),
      languages: _langs.toList(),
      specializations: _specs.toList(),
      timezone: widget.existing == null ? 'Asia/Jakarta' : null,
    );
    setState(() {
      _busy = true;
      _fieldErrors = const {};
    });
    try {
      final api = widget.services.pro;
      await (widget.existing == null ? api.apply(draft) : api.update(draft));
      if (mounted) Navigator.of(context).pop();
    } on Exception catch (e) {
      if (!mounted) return;
      setState(() => _fieldErrors = fieldErrorsOf(e));
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(SnackBar(content: Text(messageFor(e))));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(
          widget.existing == null
              ? 'Daftar sebagai profesional'
              : 'Ubah profil',
        ),
      ),
      body: AsyncStateView<(List<CodeName>, List<CodeName>)>(
        state: _refs,
        emptyMessage: '',
        offlineMessage: 'Anda sedang offline',
        retryLabel: 'Coba lagi',
        onRetry: _loadRefs,
        builder: (context, refs) {
          final (categories, specializations) = refs;
          final text = Theme.of(context).textTheme;
          return Form(
            key: _form,
            child: ListView(
              padding: const EdgeInsets.all(AppSpacing.lg),
              children: [
                DropdownButtonFormField<String>(
                  initialValue: _category,
                  decoration: InputDecoration(
                    labelText: 'Profesi',
                    errorText: _err('category'),
                  ),
                  items: [
                    for (final c in categories)
                      DropdownMenuItem(value: c.code, child: Text(c.name)),
                  ],
                  onChanged: (v) => setState(() => _category = v),
                  validator: (v) => v == null ? 'Pilih profesi' : null,
                ),
                const SizedBox(height: AppSpacing.md),
                TextFormField(
                  controller: _name,
                  decoration: InputDecoration(
                    labelText: 'Nama tampilan beserta gelar',
                    hintText: 'Rina Pratama, M.Psi., Psikolog',
                    errorText: _err('public_name'),
                  ),
                  validator: (v) =>
                      (v ?? '').trim().length < 3 ? 'Minimal 3 karakter' : null,
                ),
                const SizedBox(height: AppSpacing.md),
                TextFormField(
                  controller: _years,
                  keyboardType: TextInputType.number,
                  decoration: InputDecoration(
                    labelText: 'Lama pengalaman praktik (tahun)',
                    errorText: _err('years_experience'),
                  ),
                  validator: (v) {
                    final n = int.tryParse(v ?? '');
                    return n == null || n < 0 || n > 60
                        ? 'Isi angka 0–60'
                        : null;
                  },
                ),
                const SizedBox(height: AppSpacing.md),
                TextFormField(
                  controller: _bio,
                  maxLines: 5,
                  maxLength: 2000,
                  decoration: InputDecoration(
                    labelText: 'Tentang Anda',
                    hintText:
                        'Pendekatan dan pengalaman Anda, ditulis untuk calon klien.',
                    errorText: _err('bio'),
                  ),
                ),
                Text('Bidang yang ditangani (maks. 8)', style: text.titleSmall),
                if (_err('specializations') != null)
                  Text(
                    _err('specializations')!,
                    style: TextStyle(
                      color: Theme.of(context).colorScheme.error,
                    ),
                  ),
                const SizedBox(height: AppSpacing.sm),
                Wrap(
                  spacing: AppSpacing.sm,
                  runSpacing: AppSpacing.sm,
                  children: [
                    for (final s in specializations)
                      FilterChip(
                        label: Text(s.name),
                        selected: _specs.contains(s.code),
                        onSelected: (on) => setState(() {
                          if (!on) {
                            _specs.remove(s.code);
                          } else if (_specs.length < 8) {
                            _specs.add(s.code);
                          }
                        }),
                      ),
                  ],
                ),
                const SizedBox(height: AppSpacing.md),
                Text('Bahasa layanan (maks. 5)', style: text.titleSmall),
                if (_err('languages') != null)
                  Text(
                    _err('languages')!,
                    style: TextStyle(
                      color: Theme.of(context).colorScheme.error,
                    ),
                  ),
                const SizedBox(height: AppSpacing.sm),
                Wrap(
                  spacing: AppSpacing.sm,
                  runSpacing: AppSpacing.sm,
                  children: [
                    for (final l in _languages.entries)
                      FilterChip(
                        label: Text(l.value),
                        selected: _langs.contains(l.key),
                        onSelected: (on) => setState(() {
                          if (!on) {
                            _langs.remove(l.key);
                          } else if (_langs.length < 5) {
                            _langs.add(l.key);
                          }
                        }),
                      ),
                  ],
                ),
                const SizedBox(height: AppSpacing.lg),
                FilledButton(
                  onPressed: _busy ? null : _save,
                  child: const Text('Simpan'),
                ),
              ],
            ),
          );
        },
      ),
    );
  }
}
