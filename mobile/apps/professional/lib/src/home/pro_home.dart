import 'package:api_client/api_client.dart';
import 'package:app_core/app_core.dart';
import 'package:design_system/design_system.dart';
import 'package:material_ui/material_ui.dart';

import '../onboarding/application_form_screen.dart';
import '../onboarding/credentials_screen.dart';
import '../onboarding/document_source.dart';
import '../onboarding/offerings_screen.dart';
import '../onboarding/phone_screen.dart';
import '../schedule/schedule_screen.dart';

/// Signed-in home: onboarding checklist until verified, then bookings switch and schedule.
class ProHome extends StatefulWidget {
  const ProHome({
    super.key,
    required this.services,
    required this.session,
    required this.documents,
  });

  final AppServices services;
  final Session session;
  final DocumentSource documents;

  @override
  State<ProHome> createState() => _ProHomeState();
}

class _ProHomeState extends State<ProHome> {
  ViewState<Application?> _state = const Loading();
  List<ScheduledSession> _sessions = const [];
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
      final app = await _api.application();
      final sessions = app?.status == VerificationStatus.verified
          ? await _api.upcomingSessions()
          : const <ScheduledSession>[];
      if (!mounted) return;
      setState(() {
        _state = Content(app);
        _sessions = sessions;
      });
    } on Exception catch (e) {
      if (mounted) setState(() => _state = stateForError(e));
    }
  }

  Future<void> _open(Widget screen) async {
    await Navigator.of(
      context,
    ).push(MaterialPageRoute<void>(builder: (_) => screen));
    await _load();
  }

  Future<void> _run(Future<Application> Function() action, String done) async {
    setState(() => _busy = true);
    try {
      final app = await action();
      if (!mounted) return;
      setState(() => _state = Content(app));
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(done)));
    } on Exception catch (e) {
      if (!mounted) return;
      final missing = fieldErrorsOf(e).values.expand((v) => v).join('\n');
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            missing.isEmpty ? messageFor(e) : '${messageFor(e)}\n$missing',
          ),
        ),
      );
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Praktik saya'),
        actions: [
          IconButton(
            tooltip: 'Keluar',
            icon: const Icon(Icons.logout),
            onPressed: widget.session.signOut,
          ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: _load,
        child: AsyncStateView<Application?>(
          state: _state,
          emptyMessage: '',
          offlineMessage: 'Anda sedang offline',
          retryLabel: 'Coba lagi',
          onRetry: _load,
          builder: (context, app) =>
              app == null ? _notApplied(context) : _dashboard(context, app),
        ),
      ),
    );
  }

  Widget _notApplied(BuildContext context) {
    final phoneOk = widget.session.user?.phoneVerified ?? false;
    return ListView(
      padding: const EdgeInsets.all(AppSpacing.lg),
      children: [
        Text(
          'Bergabung sebagai profesional',
          style: Theme.of(context).textTheme.headlineSmall,
        ),
        const SizedBox(height: AppSpacing.sm),
        const Text(
          'Saat ini pendaftaran dibuka untuk psikolog dan konselor di Indonesia. '
          'Tim kami memverifikasi izin praktik Anda sebelum Anda dapat menerima klien.',
        ),
        const SizedBox(height: AppSpacing.lg),
        _Step(
          done: phoneOk,
          title: 'Verifikasi nomor telepon',
          onTap: phoneOk
              ? null
              : () => _open(PhoneScreen(session: widget.session)),
        ),
        _Step(
          done: false,
          title: 'Isi profil profesional',
          onTap: phoneOk
              ? () => _open(ApplicationFormScreen(services: widget.services))
              : null,
        ),
      ],
    );
  }

  Widget _dashboard(BuildContext context, Application app) {
    final editable = app.status.isEditable;
    return ListView(
      padding: const EdgeInsets.all(AppSpacing.lg),
      children: [
        _StatusBanner(app),
        const SizedBox(height: AppSpacing.lg),
        _Step(
          done: true,
          title: 'Profil profesional',
          subtitle: app.publicName,
          onTap: editable
              ? () => _open(
                  ApplicationFormScreen(
                    services: widget.services,
                    existing: app,
                  ),
                )
              : null,
        ),
        _Step(
          done: app.hasValidLicence,
          title: 'Dokumen izin praktik',
          subtitle: '${app.credentials.length} dokumen',
          onTap: () => _open(
            CredentialsScreen(
              services: widget.services,
              documents: widget.documents,
              editable: editable,
            ),
          ),
        ),
        _Step(
          done: app.offerings.isNotEmpty,
          title: 'Layanan dan tarif',
          subtitle: '${app.offerings.length} layanan aktif',
          onTap: () => _open(OfferingsScreen(services: widget.services)),
        ),
        _Step(
          done: true,
          title: 'Jam praktik',
          subtitle: 'Atur jam kerja mingguan dan cuti',
          onTap: () => _open(ScheduleScreen(services: widget.services)),
        ),
        const SizedBox(height: AppSpacing.lg),
        if (editable)
          FilledButton(
            onPressed: _busy
                ? null
                : () => _run(
                    _api.submit,
                    'Pendaftaran dikirim untuk diverifikasi',
                  ),
            child: const Text('Kirim untuk verifikasi'),
          ),
        if (app.status == VerificationStatus.verified) ...[
          SwitchListTile(
            title: const Text('Terima pemesanan'),
            subtitle: const Text(
              'Profil Anda tampil di pencarian dan klien bisa memesan jadwal kosong.',
            ),
            value: app.acceptingBookings,
            onChanged: _busy
                ? null
                : (on) => _run(
                    () => _api.setAcceptingBookings(on),
                    on ? 'Pemesanan dibuka' : 'Pemesanan ditutup',
                  ),
          ),
          const SizedBox(height: AppSpacing.md),
          Text(
            'Jadwal mendatang',
            style: Theme.of(context).textTheme.titleMedium,
          ),
          if (_sessions.isEmpty)
            const Padding(
              padding: EdgeInsets.symmetric(vertical: AppSpacing.md),
              child: Text('Belum ada sesi terjadwal.'),
            ),
          for (final s in _sessions)
            ListTile(
              contentPadding: EdgeInsets.zero,
              title: Text(Fmt.dateTime(s.startsAt)),
              subtitle: Text(
                '${Fmt.method(s.method)} · ${Fmt.duration(s.durationMin)}',
              ),
              trailing: Text(
                s.status == AppointmentStatus.confirmed
                    ? 'Terkonfirmasi'
                    : 'Belum dibayar',
              ),
            ),
        ],
      ],
    );
  }
}

class _StatusBanner extends StatelessWidget {
  const _StatusBanner(this.app);

  final Application app;

  @override
  Widget build(BuildContext context) {
    final (icon, title, body) = switch (app.status) {
      VerificationStatus.draft => (
        Icons.edit_note,
        'Lengkapi pendaftaran',
        'Lengkapi semua langkah lalu kirim untuk diverifikasi.',
      ),
      VerificationStatus.submitted => (
        Icons.hourglass_top,
        'Sedang diverifikasi',
        'Tim kami memeriksa dokumen Anda. Data tidak dapat diubah selama peninjauan.',
      ),
      VerificationStatus.verified => (
        Icons.verified,
        'Terverifikasi',
        app.acceptingBookings
            ? 'Profil Anda tampil untuk klien.'
            : 'Buka pemesanan agar klien dapat memesan.',
      ),
      VerificationStatus.rejected => (
        Icons.report_outlined,
        'Perlu perbaikan',
        app.rejectionReason ?? 'Perbaiki data Anda lalu kirim ulang.',
      ),
      VerificationStatus.suspended => (
        Icons.block,
        'Akun praktik ditangguhkan',
        'Pemesanan ditutup. Hubungi tim kami untuk informasi lebih lanjut.',
      ),
    };
    return Card(
      color: AppColors.primaryContainer,
      child: ListTile(
        leading: Icon(icon, color: AppColors.onSurface),
        title: Text(title),
        subtitle: Text(body),
      ),
    );
  }
}

class _Step extends StatelessWidget {
  const _Step({
    required this.done,
    required this.title,
    this.subtitle,
    this.onTap,
  });

  final bool done;
  final String title;
  final String? subtitle;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return ListTile(
      contentPadding: EdgeInsets.zero,
      leading: Icon(
        done ? Icons.check_circle : Icons.radio_button_unchecked,
        color: done ? AppColors.primary : AppColors.onSurfaceMuted,
        semanticLabel: done ? 'Selesai' : 'Belum selesai',
      ),
      title: Text(title),
      subtitle: subtitle == null ? null : Text(subtitle!),
      trailing: onTap == null ? null : const Icon(Icons.chevron_right),
      onTap: onTap,
      enabled: onTap != null || done,
    );
  }
}
