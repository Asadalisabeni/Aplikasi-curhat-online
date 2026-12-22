import 'package:api_client/api_client.dart';
import 'package:app_core/app_core.dart';
import 'package:design_system/design_system.dart';
import 'package:material_ui/material_ui.dart';

import 'discovery_controller.dart';
import 'professional_screen.dart';

class DiscoveryScreen extends StatefulWidget {
  const DiscoveryScreen({
    super.key,
    required this.services,
    required this.session,
  });

  final AppServices services;
  final Session session;

  @override
  State<DiscoveryScreen> createState() => _DiscoveryScreenState();
}

class _DiscoveryScreenState extends State<DiscoveryScreen> {
  late final DiscoveryController _c = DiscoveryController(
    widget.services.discovery,
  )..start();

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Cari profesional'),
        actions: [EmergencyHelpButton(label: 'Bantuan', onPressed: () {})],
      ),
      body: ListenableBuilder(
        listenable: _c,
        builder: (context, _) => Column(
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(
                AppSpacing.md,
                AppSpacing.sm,
                AppSpacing.md,
                0,
              ),
              child: TextField(
                onChanged: _c.search,
                textInputAction: TextInputAction.search,
                decoration: const InputDecoration(
                  prefixIcon: Icon(Icons.search),
                  hintText: 'Nama atau topik, mis. kecemasan',
                  border: OutlineInputBorder(),
                ),
              ),
            ),
            _Filters(controller: _c),
            Expanded(
              child: RefreshIndicator(
                onRefresh: _c.reload,
                child: AsyncStateView<List<ProfessionalProfile>>(
                  state: _c.state,
                  emptyMessage:
                      'Belum ada profesional yang cocok. Coba ubah filter.',
                  offlineMessage: 'Anda sedang offline',
                  retryLabel: 'Coba lagi',
                  onRetry: _c.reload,
                  builder: (context, items) => ListView.builder(
                    padding: const EdgeInsets.all(AppSpacing.md),
                    itemCount: items.length + (_c.hasMore ? 1 : 0),
                    itemBuilder: (context, i) {
                      if (i == items.length) {
                        return Center(
                          child: TextButton(
                            onPressed: _c.loadingMore ? null : _c.loadMore,
                            child: const Text('Muat lebih banyak'),
                          ),
                        );
                      }
                      return ProfessionalCard(
                        professional: items[i],
                        onTap: () => Navigator.of(context).push(
                          MaterialPageRoute<void>(
                            builder: (_) => ProfessionalScreen(
                              services: widget.services,
                              session: widget.session,
                              professionalId: items[i].id,
                            ),
                          ),
                        ),
                      );
                    },
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _Filters extends StatelessWidget {
  const _Filters({required this.controller});

  final DiscoveryController controller;

  @override
  Widget build(BuildContext context) {
    final q = controller.query;
    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      padding: const EdgeInsets.symmetric(
        horizontal: AppSpacing.md,
        vertical: AppSpacing.sm,
      ),
      child: Row(
        spacing: AppSpacing.sm,
        children: [
          for (final c in controller.categories)
            FilterChip(
              label: Text(c.name),
              selected: q.category == c.code,
              onSelected: (on) => controller.update(
                q.copyWith(category: () => on ? c.code : null),
              ),
            ),
          for (final m in ConsultationMethod.values)
            FilterChip(
              label: Text(Fmt.method(m)),
              selected: q.method == m,
              onSelected: (on) =>
                  controller.update(q.copyWith(method: () => on ? m : null)),
            ),
          PopupMenuButton<DiscoverySort>(
            tooltip: 'Urutkan',
            initialValue: q.sort,
            onSelected: (s) => controller.update(q.copyWith(sort: s)),
            itemBuilder: (_) => const [
              PopupMenuItem(
                value: DiscoverySort.recommended,
                child: Text('Rekomendasi'),
              ),
              PopupMenuItem(
                value: DiscoverySort.priceAsc,
                child: Text('Harga terendah'),
              ),
              PopupMenuItem(
                value: DiscoverySort.priceDesc,
                child: Text('Harga tertinggi'),
              ),
              PopupMenuItem(
                value: DiscoverySort.experience,
                child: Text('Paling berpengalaman'),
              ),
            ],
            child: const Chip(
              avatar: Icon(Icons.sort, size: 18),
              label: Text('Urutkan'),
            ),
          ),
        ],
      ),
    );
  }
}

class ProfessionalCard extends StatelessWidget {
  const ProfessionalCard({
    super.key,
    required this.professional,
    required this.onTap,
  });

  final ProfessionalProfile professional;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final p = professional;
    final text = Theme.of(context).textTheme;
    final price = p.fromPrice;
    return Card(
      margin: const EdgeInsets.only(bottom: AppSpacing.md),
      child: InkWell(
        borderRadius: BorderRadius.circular(AppRadius.card),
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(AppSpacing.md),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: AppSpacing.xs,
            children: [
              Row(
                children: [
                  Expanded(child: Text(p.publicName, style: text.titleMedium)),
                  const Icon(
                    Icons.verified,
                    size: 18,
                    color: AppColors.primary,
                    semanticLabel: 'Terverifikasi',
                  ),
                ],
              ),
              Text(
                '${p.category.name} · ${p.yearsExperience} tahun pengalaman',
                style: text.bodyMedium,
              ),
              if (p.specializations.isNotEmpty)
                Text(
                  p.specializations.map((s) => s.name).join(', '),
                  style: text.bodySmall?.copyWith(
                    color: AppColors.onSurfaceMuted,
                  ),
                ),
              if (price != null)
                Text('Mulai ${Fmt.money(price)}', style: text.labelLarge),
            ],
          ),
        ),
      ),
    );
  }
}
