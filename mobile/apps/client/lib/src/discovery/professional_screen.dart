import 'package:api_client/api_client.dart';
import 'package:app_core/app_core.dart';
import 'package:design_system/design_system.dart';
import 'package:material_ui/material_ui.dart';

import '../booking/slot_picker_screen.dart';

class ProfessionalScreen extends StatefulWidget {
  const ProfessionalScreen({
    super.key,
    required this.services,
    required this.session,
    required this.professionalId,
  });

  final AppServices services;
  final Session session;
  final String professionalId;

  @override
  State<ProfessionalScreen> createState() => _ProfessionalScreenState();
}

class _ProfessionalScreenState extends State<ProfessionalScreen> {
  ViewState<ProfessionalProfile> _state = const Loading();

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _state = const Loading());
    try {
      final p = await widget.services.discovery.profile(widget.professionalId);
      if (mounted) setState(() => _state = Content(p));
    } on Exception catch (e) {
      if (mounted) setState(() => _state = stateForError(e));
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Profil profesional')),
      body: AsyncStateView<ProfessionalProfile>(
        state: _state,
        emptyMessage: '',
        offlineMessage: 'Anda sedang offline',
        retryLabel: 'Coba lagi',
        onRetry: _load,
        builder: (context, p) {
          final text = Theme.of(context).textTheme;
          return ListView(
            padding: const EdgeInsets.all(AppSpacing.lg),
            children: [
              Text(p.publicName, style: text.headlineSmall),
              const SizedBox(height: AppSpacing.xs),
              Row(
                children: [
                  const Icon(
                    Icons.verified,
                    size: 18,
                    color: AppColors.primary,
                  ),
                  const SizedBox(width: AppSpacing.xs),
                  Expanded(
                    child: Text(
                      '${p.category.name} terverifikasi · ${p.yearsExperience} tahun pengalaman',
                    ),
                  ),
                ],
              ),
              if (p.bio != null && p.bio!.isNotEmpty) ...[
                const SizedBox(height: AppSpacing.md),
                Text(p.bio!, style: text.bodyLarge),
              ],
              const SizedBox(height: AppSpacing.md),
              Wrap(
                spacing: AppSpacing.sm,
                runSpacing: AppSpacing.sm,
                children: [
                  for (final s in p.specializations) Chip(label: Text(s.name)),
                ],
              ),
              const SizedBox(height: AppSpacing.sm),
              Text(
                'Bahasa: ${p.languages.map((l) => l.toUpperCase()).join(', ')}',
                style: text.bodyMedium,
              ),
              const SizedBox(height: AppSpacing.lg),
              Text('Pilih layanan', style: text.titleMedium),
              const SizedBox(height: AppSpacing.sm),
              for (final o in p.offerings)
                Card(
                  child: ListTile(
                    leading: Icon(_methodIcon(o.method)),
                    title: Text(
                      '${Fmt.method(o.method)} · ${Fmt.duration(o.durationMin)}',
                    ),
                    subtitle: Text(Fmt.money(o.price)),
                    trailing: const Icon(Icons.chevron_right),
                    onTap: () => Navigator.of(context).push(
                      MaterialPageRoute<void>(
                        builder: (_) => SlotPickerScreen(
                          services: widget.services,
                          session: widget.session,
                          professional: p,
                          offering: o,
                        ),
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

IconData _methodIcon(ConsultationMethod m) => switch (m) {
  ConsultationMethod.chat => Icons.chat_bubble_outline,
  ConsultationMethod.voice => Icons.call_outlined,
  ConsultationMethod.video => Icons.videocam_outlined,
};
