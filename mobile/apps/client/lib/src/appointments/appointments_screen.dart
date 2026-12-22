import 'package:api_client/api_client.dart';
import 'package:app_core/app_core.dart';
import 'package:design_system/design_system.dart';
import 'package:material_ui/material_ui.dart';

import '../app.dart';

class AppointmentsScreen extends StatefulWidget {
  const AppointmentsScreen({
    super.key,
    required this.services,
    required this.session,
  });

  final AppServices services;
  final Session session;

  @override
  State<AppointmentsScreen> createState() => _AppointmentsScreenState();
}

class _AppointmentsScreenState extends State<AppointmentsScreen> {
  AppointmentFilter _filter = AppointmentFilter.upcoming;
  ViewState<List<Appointment>> _state = const Loading();

  @override
  void initState() {
    super.initState();
    widget.session.addListener(_onSession);
    _load();
  }

  @override
  void dispose() {
    widget.session.removeListener(_onSession);
    super.dispose();
  }

  void _onSession() => _load();

  Future<void> _load() async {
    if (!widget.session.isSignedIn) return setState(() {});
    setState(() => _state = const Loading());
    try {
      final items = await widget.services.booking.list(_filter);
      if (mounted) {
        setState(() => _state = items.isEmpty ? const Empty() : Content(items));
      }
    } on Exception catch (e) {
      if (mounted) setState(() => _state = stateForError(e));
    }
  }

  Future<void> _cancel(Appointment a) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Batalkan jadwal?'),
        content: Text(
          '${Fmt.dateTime(a.startsAt)} akan dilepas dan bisa dipesan orang lain.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Kembali'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Batalkan'),
          ),
        ],
      ),
    );
    if (ok != true || !mounted) return;
    try {
      await widget.services.booking.cancel(
        a.id,
        idempotencyKey: newIdempotencyKey(),
      );
      if (!mounted) return;
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(const SnackBar(content: Text('Jadwal dibatalkan')));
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
      appBar: AppBar(title: const Text('Janji saya')),
      body: ListenableBuilder(
        listenable: widget.session,
        builder: (context, _) {
          if (!widget.session.isSignedIn) {
            return Center(
              child: Padding(
                padding: const EdgeInsets.all(AppSpacing.lg),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    const Text(
                      'Masuk untuk melihat jadwal sesi Anda.',
                      textAlign: TextAlign.center,
                    ),
                    const SizedBox(height: AppSpacing.md),
                    FilledButton(
                      onPressed: () => ensureSignedIn(
                        context,
                        widget.services,
                        widget.session,
                      ),
                      child: const Text('Masuk'),
                    ),
                  ],
                ),
              ),
            );
          }
          return Column(
            children: [
              Padding(
                padding: const EdgeInsets.all(AppSpacing.md),
                child: SegmentedButton<AppointmentFilter>(
                  segments: const [
                    ButtonSegment(
                      value: AppointmentFilter.upcoming,
                      label: Text('Mendatang'),
                    ),
                    ButtonSegment(
                      value: AppointmentFilter.past,
                      label: Text('Selesai'),
                    ),
                    ButtonSegment(
                      value: AppointmentFilter.cancelled,
                      label: Text('Dibatalkan'),
                    ),
                  ],
                  selected: {_filter},
                  onSelectionChanged: (s) {
                    setState(() => _filter = s.single);
                    _load();
                  },
                ),
              ),
              Expanded(
                child: RefreshIndicator(
                  onRefresh: _load,
                  child: AsyncStateView<List<Appointment>>(
                    state: _state,
                    emptyMessage: switch (_filter) {
                      AppointmentFilter.upcoming =>
                        'Belum ada jadwal mendatang.',
                      AppointmentFilter.past => 'Belum ada sesi yang selesai.',
                      AppointmentFilter.cancelled =>
                        'Tidak ada jadwal yang dibatalkan.',
                    },
                    offlineMessage: 'Anda sedang offline',
                    retryLabel: 'Coba lagi',
                    onRetry: _load,
                    builder: (context, items) => ListView(
                      padding: const EdgeInsets.symmetric(
                        horizontal: AppSpacing.md,
                      ),
                      children: [
                        for (final a in items)
                          _AppointmentCard(a, onCancel: () => _cancel(a)),
                      ],
                    ),
                  ),
                ),
              ),
            ],
          );
        },
      ),
    );
  }
}

class _AppointmentCard extends StatelessWidget {
  const _AppointmentCard(this.a, {required this.onCancel});

  final Appointment a;
  final VoidCallback onCancel;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    return Card(
      margin: const EdgeInsets.only(bottom: AppSpacing.md),
      child: Padding(
        padding: const EdgeInsets.all(AppSpacing.md),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: AppSpacing.xs,
          children: [
            Text(a.professionalName ?? 'Profesional', style: text.titleMedium),
            Text(Fmt.dateTime(a.startsAt)),
            Text(
              '${Fmt.method(a.method)} · ${Fmt.duration(a.durationMin)} · ${Fmt.money(a.price)}',
            ),
            Text(
              statusLabel(a),
              style: text.labelLarge?.copyWith(color: AppColors.primary),
            ),
            if (a.status.clientCancellable)
              Align(
                alignment: Alignment.centerRight,
                child: TextButton(
                  onPressed: onCancel,
                  child: const Text('Batalkan'),
                ),
              ),
          ],
        ),
      ),
    );
  }
}

String statusLabel(Appointment a) => switch (a.status) {
  AppointmentStatus.held =>
    a.holdExpiresAt == null
        ? 'Menunggu pembayaran'
        : 'Ditahan sampai ${Fmt.time(a.holdExpiresAt!)} · menunggu pembayaran',
  AppointmentStatus.pendingPayment => 'Menunggu pembayaran',
  AppointmentStatus.confirmed => 'Terkonfirmasi',
  AppointmentStatus.inProgress => 'Sedang berlangsung',
  AppointmentStatus.completed => 'Selesai',
  AppointmentStatus.cancelled => 'Dibatalkan',
  AppointmentStatus.expired => 'Kedaluwarsa (tidak dibayar)',
  AppointmentStatus.noShow => 'Tidak hadir',
};
