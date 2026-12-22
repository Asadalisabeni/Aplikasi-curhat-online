import 'package:api_client/api_client.dart';
import 'package:app_core/app_core.dart';
import 'package:design_system/design_system.dart';
import 'package:material_ui/material_ui.dart';

/// Weekly working hours plus one-off blocked periods (leave, conferences).
class ScheduleScreen extends StatefulWidget {
  const ScheduleScreen({super.key, required this.services});

  final AppServices services;

  @override
  State<ScheduleScreen> createState() => _ScheduleScreenState();
}

class _ScheduleScreenState extends State<ScheduleScreen> {
  ViewState<(WeeklySchedule, List<BlockedPeriod>)> _state = const Loading();
  List<AvailabilityRule> _rules = [];
  bool _dirty = false;
  bool _busy = false;

  ProApi get _api => widget.services.pro;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _state = const Loading());
    try {
      final data = (await _api.schedule(), await _api.blockedPeriods());
      if (!mounted) return;
      setState(() {
        _state = Content(data);
        _rules = [...data.$1.rules];
        _dirty = false;
      });
    } on Exception catch (e) {
      if (mounted) setState(() => _state = stateForError(e));
    }
  }

  /// Times on the backend's 15-minute grid.
  Future<String?> _pickTime(String initial) async {
    final parts = initial.split(':');
    final t = await showTimePicker(
      context: context,
      initialTime: TimeOfDay(
        hour: int.parse(parts[0]),
        minute: int.parse(parts[1]),
      ),
      initialEntryMode: TimePickerEntryMode.input,
    );
    if (t == null) return null;
    final minute = (t.minute ~/ 15) * 15;
    return '${t.hour.toString().padLeft(2, '0')}:${minute.toString().padLeft(2, '0')}';
  }

  Future<void> _addRule(int weekday) async {
    final start = await _pickTime('09:00');
    if (start == null || !mounted) return;
    final end = await _pickTime('17:00');
    if (end == null) return;
    setState(() {
      _rules.add(AvailabilityRule(weekday: weekday, start: start, end: end));
      _dirty = true;
    });
  }

  Future<void> _saveRules() async {
    setState(() => _busy = true);
    try {
      await _api.replaceSchedule(_rules);
      if (!mounted) return;
      setState(() => _dirty = false);
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(const SnackBar(content: Text('Jam praktik disimpan')));
    } on Exception catch (e) {
      if (!mounted) return;
      final details = fieldErrorsOf(
        e,
      ).values.expand((v) => v).toSet().join('\n');
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(details.isEmpty ? messageFor(e) : details)),
      );
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _addBlock() async {
    final now = DateTime.now();
    final range = await showDateRangePicker(
      context: context,
      firstDate: now,
      lastDate: now.add(const Duration(days: 364)),
      helpText: 'Pilih tanggal libur',
    );
    if (range == null) return;
    try {
      final start = range.start.isBefore(now)
          ? now.add(const Duration(minutes: 1))
          : range.start;
      await _api.addBlockedPeriod(
        startsAt: start,
        endsAt: DateTime(range.end.year, range.end.month, range.end.day + 1),
        reason: 'Libur',
      );
      await _load();
    } on Exception catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(messageFor(e))));
      }
    }
  }

  Future<void> _removeBlock(BlockedPeriod b) async {
    try {
      await _api.removeBlockedPeriod(b.id);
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
      appBar: AppBar(title: const Text('Jam praktik')),
      body: AsyncStateView<(WeeklySchedule, List<BlockedPeriod>)>(
        state: _state,
        emptyMessage: '',
        offlineMessage: 'Anda sedang offline',
        retryLabel: 'Coba lagi',
        onRetry: _load,
        builder: (context, data) {
          final (schedule, blocks) = data;
          final text = Theme.of(context).textTheme;
          return ListView(
            padding: const EdgeInsets.all(AppSpacing.md),
            children: [
              Text(
                'Jam kerja mingguan (${schedule.timezone})',
                style: text.titleMedium,
              ),
              for (var day = 1; day <= 7; day++)
                ListTile(
                  contentPadding: EdgeInsets.zero,
                  title: Text(Fmt.weekday(day)),
                  subtitle: Wrap(
                    spacing: AppSpacing.xs,
                    runSpacing: AppSpacing.xs,
                    children: [
                      for (final r in _rules.where((r) => r.weekday == day))
                        InputChip(
                          label: Text('${r.start}–${r.end}'),
                          onDeleted: () => setState(() {
                            _rules.remove(r);
                            _dirty = true;
                          }),
                          deleteButtonTooltipMessage: 'Hapus jam',
                        ),
                      if (!_rules.any((r) => r.weekday == day))
                        const Text('Libur'),
                    ],
                  ),
                  trailing: IconButton(
                    tooltip: 'Tambah jam ${Fmt.weekday(day)}',
                    icon: const Icon(Icons.add),
                    onPressed: () => _addRule(day),
                  ),
                ),
              FilledButton(
                onPressed: !_dirty || _busy ? null : _saveRules,
                child: const Text('Simpan jam kerja'),
              ),
              const SizedBox(height: AppSpacing.xl),
              Row(
                children: [
                  Expanded(
                    child: Text('Cuti dan libur', style: text.titleMedium),
                  ),
                  TextButton.icon(
                    icon: const Icon(Icons.event_busy),
                    label: const Text('Tambah'),
                    onPressed: _addBlock,
                  ),
                ],
              ),
              if (blocks.isEmpty) const Text('Tidak ada periode libur.'),
              for (final b in blocks)
                ListTile(
                  contentPadding: EdgeInsets.zero,
                  title: Text(
                    '${Fmt.date(b.startsAt)} – ${Fmt.date(b.endsAt.subtract(const Duration(minutes: 1)))}',
                  ),
                  subtitle: b.reason == null ? null : Text(b.reason!),
                  trailing: IconButton(
                    tooltip: 'Hapus periode libur',
                    icon: const Icon(Icons.delete_outline),
                    onPressed: () => _removeBlock(b),
                  ),
                ),
            ],
          );
        },
      ),
    );
  }
}
