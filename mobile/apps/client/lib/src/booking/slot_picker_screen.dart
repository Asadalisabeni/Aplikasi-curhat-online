import 'package:api_client/api_client.dart';
import 'package:app_core/app_core.dart';
import 'package:design_system/design_system.dart';
import 'package:material_ui/material_ui.dart';

import '../app.dart';
import 'booking_held_screen.dart';

/// Shows two weeks of open start times and holds the chosen one.
class SlotPickerScreen extends StatefulWidget {
  const SlotPickerScreen({
    super.key,
    required this.services,
    required this.session,
    required this.professional,
    required this.offering,
    this.now,
  });

  final AppServices services;
  final Session session;
  final ProfessionalProfile professional;
  final Offering offering;

  /// For tests.
  final DateTime Function()? now;

  @override
  State<SlotPickerScreen> createState() => _SlotPickerScreenState();
}

class _SlotPickerScreenState extends State<SlotPickerScreen> {
  static const _windowDays = 14;

  ViewState<Map<DateTime, List<DateTime>>> _state = const Loading();
  DateTime? _day;
  DateTime? _slot;
  bool _booking = false;

  /// One key per chosen slot: a retry of the same booking reuses it, a different slot gets a new one.
  String? _idempotencyKey;

  DateTime get _now => (widget.now ?? DateTime.now)();

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _state = const Loading();
      _slot = null;
    });
    try {
      final from = _now;
      final a = await widget.services.discovery.availability(
        professionalId: widget.professional.id,
        offeringId: widget.offering.id,
        from: from,
        to: from.add(const Duration(days: _windowDays)),
      );
      final byDay = <DateTime, List<DateTime>>{};
      for (final s in a.slots) {
        final l = s.toLocal();
        byDay.putIfAbsent(DateTime(l.year, l.month, l.day), () => []).add(s);
      }
      if (!mounted) return;
      setState(() {
        _state = byDay.isEmpty ? const Empty() : Content(byDay);
        _day = byDay.isEmpty
            ? null
            : (byDay.containsKey(_day) ? _day : byDay.keys.first);
      });
    } on Exception catch (e) {
      if (mounted) setState(() => _state = stateForError(e));
    }
  }

  void _choose(DateTime slot) => setState(() {
    if (_slot != slot) _idempotencyKey = newIdempotencyKey();
    _slot = slot;
  });

  Future<void> _book() async {
    final slot = _slot;
    if (slot == null) return;
    final signedIn = await ensureSignedIn(
      context,
      widget.services,
      widget.session,
      intro:
          'Masuk atau daftar untuk memesan sesi. Data Anda dijaga kerahasiaannya.',
    );
    if (!signedIn || !mounted) return;

    setState(() => _booking = true);
    try {
      final appointment = await widget.services.booking.hold(
        professionalId: widget.professional.id,
        offeringId: widget.offering.id,
        startsAt: slot,
        idempotencyKey: _idempotencyKey ??= newIdempotencyKey(),
      );
      if (!mounted) return;
      await Navigator.of(context).pushReplacement(
        MaterialPageRoute<void>(
          builder: (_) => BookingHeldScreen(
            appointment: appointment,
            professionalName: widget.professional.publicName,
          ),
        ),
      );
    } on Exception catch (e) {
      if (!mounted) return;
      final slug = problemOf(e)?.slug;
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(SnackBar(content: Text(messageFor(e))));
      if (slug == 'slot-unavailable' || slug == 'professional-unavailable') {
        _idempotencyKey = null;
        await _load();
      }
    } finally {
      if (mounted) setState(() => _booking = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final o = widget.offering;
    return Scaffold(
      appBar: AppBar(title: const Text('Pilih jadwal')),
      body: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.all(AppSpacing.md),
            child: Text(
              '${widget.professional.publicName}\n${Fmt.method(o.method)} · ${Fmt.duration(o.durationMin)} · ${Fmt.money(o.price)}',
              style: Theme.of(context).textTheme.bodyLarge,
            ),
          ),
          Expanded(
            child: AsyncStateView<Map<DateTime, List<DateTime>>>(
              state: _state,
              emptyMessage: 'Belum ada jadwal kosong dalam 2 minggu ke depan.',
              offlineMessage: 'Anda sedang offline',
              retryLabel: 'Coba lagi',
              onRetry: _load,
              builder: (context, byDay) => _SlotGrid(
                byDay: byDay,
                day: _day,
                slot: _slot,
                onDay: (d) => setState(() {
                  _day = d;
                  _slot = null;
                }),
                onSlot: _choose,
              ),
            ),
          ),
          SafeArea(
            minimum: const EdgeInsets.all(AppSpacing.md),
            child: FilledButton(
              onPressed: _slot == null || _booking ? null : _book,
              child: Text(
                _slot == null ? 'Pilih waktu' : 'Pesan ${Fmt.dateTime(_slot!)}',
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _SlotGrid extends StatelessWidget {
  const _SlotGrid({
    required this.byDay,
    required this.day,
    required this.slot,
    required this.onDay,
    required this.onSlot,
  });

  final Map<DateTime, List<DateTime>> byDay;
  final DateTime? day;
  final DateTime? slot;
  final ValueChanged<DateTime> onDay;
  final ValueChanged<DateTime> onSlot;

  @override
  Widget build(BuildContext context) {
    final slots = byDay[day] ?? const <DateTime>[];
    return ListView(
      padding: const EdgeInsets.symmetric(horizontal: AppSpacing.md),
      children: [
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          child: Row(
            spacing: AppSpacing.sm,
            children: [
              for (final d in byDay.keys)
                ChoiceChip(
                  label: Text(Fmt.shortDay(d)),
                  selected: d == day,
                  onSelected: (_) => onDay(d),
                ),
            ],
          ),
        ),
        if (day != null) ...[
          const SizedBox(height: AppSpacing.md),
          Text(Fmt.date(day!), style: Theme.of(context).textTheme.titleMedium),
          const SizedBox(height: AppSpacing.sm),
          Wrap(
            spacing: AppSpacing.sm,
            runSpacing: AppSpacing.sm,
            children: [
              for (final s in slots)
                ChoiceChip(
                  label: Text(Fmt.time(s)),
                  selected: s == slot,
                  onSelected: (_) => onSlot(s),
                ),
            ],
          ),
          const SizedBox(height: AppSpacing.md),
          Text(
            'Waktu ditampilkan sesuai zona waktu perangkat Anda.',
            style: Theme.of(context).textTheme.bodySmall,
          ),
        ],
      ],
    );
  }
}
