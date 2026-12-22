import 'package:api_client/api_client.dart';
import 'package:app_core/app_core.dart';
import 'package:design_system/design_system.dart';
import 'package:material_ui/material_ui.dart';

/// Shown after a slot is held. Payment arrives in Phase 6; until then the hold simply expires.
class BookingHeldScreen extends StatelessWidget {
  const BookingHeldScreen({
    super.key,
    required this.appointment,
    required this.professionalName,
  });

  final Appointment appointment;
  final String professionalName;

  @override
  Widget build(BuildContext context) {
    final a = appointment;
    final text = Theme.of(context).textTheme;
    return Scaffold(
      appBar: AppBar(
        title: const Text('Slot ditahan'),
        automaticallyImplyLeading: false,
      ),
      body: ListView(
        padding: const EdgeInsets.all(AppSpacing.lg),
        children: [
          const Icon(Icons.event_available, size: 56, color: AppColors.primary),
          const SizedBox(height: AppSpacing.md),
          Text(
            'Jadwal Anda kami tahan',
            style: text.headlineSmall,
            textAlign: TextAlign.center,
          ),
          const SizedBox(height: AppSpacing.lg),
          Card(
            child: Padding(
              padding: const EdgeInsets.all(AppSpacing.md),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: AppSpacing.xs,
                children: [
                  Text(professionalName, style: text.titleMedium),
                  Text(Fmt.dateTime(a.startsAt)),
                  Text(
                    '${Fmt.method(a.method)} · ${Fmt.duration(a.durationMin)}',
                  ),
                  Text(Fmt.money(a.price), style: text.titleSmall),
                ],
              ),
            ),
          ),
          if (a.holdExpiresAt != null) ...[
            const SizedBox(height: AppSpacing.md),
            Text(
              'Slot ditahan sampai pukul ${Fmt.time(a.holdExpiresAt!)}. '
              'Pembayaran belum tersedia di versi ini; tanpa pembayaran, slot otomatis dilepas.',
              style: text.bodyMedium,
            ),
          ],
          const SizedBox(height: AppSpacing.lg),
          FilledButton(
            onPressed: () => Navigator.of(context).popUntil((r) => r.isFirst),
            child: const Text('Selesai'),
          ),
        ],
      ),
    );
  }
}
