import 'package:material_ui/material_ui.dart';

/// Always-reachable help entry point (SAF-01). Contacts come from the backend per country and are
/// cached for offline use (SAF-02, SAF-03); this widget only opens the help screen.
class EmergencyHelpButton extends StatelessWidget {
  const EmergencyHelpButton({
    super.key,
    required this.label,
    required this.onPressed,
  });

  final String label;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      button: true,
      label: label,
      child: TextButton.icon(
        onPressed: onPressed,
        icon: const Icon(Icons.support_outlined),
        label: Text(label),
      ),
    );
  }
}
