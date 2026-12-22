import 'package:api_client/api_client.dart';
import 'package:app_core/app_core.dart';
import 'package:design_system/design_system.dart';
import 'package:material_ui/material_ui.dart';

/// Edits the full list of services in one save (`PUT /pro/offerings`).
class OfferingsScreen extends StatefulWidget {
  const OfferingsScreen({super.key, required this.services});

  final AppServices services;

  @override
  State<OfferingsScreen> createState() => _OfferingsScreenState();
}

class _Row {
  _Row(this.method, this.duration, String price)
    : price = TextEditingController(text: price);

  ConsultationMethod method;
  int duration;
  final TextEditingController price;
}

class _OfferingsScreenState extends State<OfferingsScreen> {
  static const _durations = [30, 45, 60, 90];

  ViewState<List<_Row>> _state = const Loading();
  Map<String, List<String>> _errors = const {};
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    final s = _state;
    if (s is Content<List<_Row>>) {
      for (final r in s.data) {
        r.price.dispose();
      }
    }
    super.dispose();
  }

  Future<void> _load() async {
    setState(() => _state = const Loading());
    try {
      final items = await widget.services.pro.offerings();
      final rows = [
        for (final o in items)
          _Row(o.method, o.durationMin, (o.price.minor ~/ 100).toString()),
      ];
      if (rows.isEmpty) rows.add(_Row(ConsultationMethod.video, 60, ''));
      if (mounted) setState(() => _state = Content(rows));
    } on Exception catch (e) {
      if (mounted) setState(() => _state = stateForError(e));
    }
  }

  Future<void> _save(List<_Row> rows) async {
    final drafts = <OfferingDraft>[];
    for (final r in rows) {
      final minor = Fmt.rupiahToMinor(r.price.text);
      if (minor == null) {
        setState(
          () => _errors = {
            'offerings.${rows.indexOf(r)}.price_minor': ['Isi tarif'],
          },
        );
        return;
      }
      drafts.add(
        OfferingDraft(
          method: r.method,
          durationMin: r.duration,
          priceMinor: minor,
        ),
      );
    }
    setState(() {
      _busy = true;
      _errors = const {};
    });
    try {
      await widget.services.pro.replaceOfferings(drafts);
      if (mounted) Navigator.of(context).pop();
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
    return Scaffold(
      appBar: AppBar(title: const Text('Layanan dan tarif')),
      body: AsyncStateView<List<_Row>>(
        state: _state,
        emptyMessage: '',
        offlineMessage: 'Anda sedang offline',
        retryLabel: 'Coba lagi',
        onRetry: _load,
        builder: (context, rows) => ListView(
          padding: const EdgeInsets.all(AppSpacing.md),
          children: [
            for (final (i, r) in rows.indexed)
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(AppSpacing.md),
                  child: Column(
                    spacing: AppSpacing.sm,
                    children: [
                      Row(
                        spacing: AppSpacing.sm,
                        children: [
                          Expanded(
                            child: DropdownButtonFormField<ConsultationMethod>(
                              initialValue: r.method,
                              decoration: const InputDecoration(
                                labelText: 'Metode',
                              ),
                              items: [
                                for (final m in ConsultationMethod.values)
                                  DropdownMenuItem(
                                    value: m,
                                    child: Text(Fmt.method(m)),
                                  ),
                              ],
                              onChanged: (m) => setState(() => r.method = m!),
                            ),
                          ),
                          Expanded(
                            child: DropdownButtonFormField<int>(
                              initialValue: r.duration,
                              decoration: const InputDecoration(
                                labelText: 'Durasi',
                              ),
                              items: [
                                for (final d in _durations)
                                  DropdownMenuItem(
                                    value: d,
                                    child: Text(Fmt.duration(d)),
                                  ),
                              ],
                              onChanged: (d) => setState(() => r.duration = d!),
                            ),
                          ),
                        ],
                      ),
                      Row(
                        children: [
                          Expanded(
                            child: TextField(
                              controller: r.price,
                              keyboardType: TextInputType.number,
                              decoration: InputDecoration(
                                labelText: 'Tarif per sesi',
                                prefixText: 'Rp',
                                errorText:
                                    _errors['offerings.$i.price_minor']
                                        ?.first ??
                                    _errors['offerings.$i.duration_min']?.first,
                              ),
                            ),
                          ),
                          IconButton(
                            tooltip: 'Hapus layanan',
                            icon: const Icon(Icons.delete_outline),
                            onPressed: rows.length == 1
                                ? null
                                : () => setState(
                                    () => rows.removeAt(i).price.dispose(),
                                  ),
                          ),
                        ],
                      ),
                    ],
                  ),
                ),
              ),
            if (_errors['offerings'] != null)
              Text(
                _errors['offerings']!.first,
                style: TextStyle(color: Theme.of(context).colorScheme.error),
              ),
            TextButton.icon(
              icon: const Icon(Icons.add),
              label: const Text('Tambah layanan'),
              onPressed: rows.length >= 12
                  ? null
                  : () => setState(
                      () => rows.add(_Row(ConsultationMethod.chat, 45, '')),
                    ),
            ),
            const SizedBox(height: AppSpacing.md),
            FilledButton(
              onPressed: _busy ? null : () => _save(rows),
              child: const Text('Simpan'),
            ),
          ],
        ),
      ),
    );
  }
}
