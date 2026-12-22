import 'package:material_ui/material_ui.dart';

import 'tokens.dart';

/// The five states every data screen must handle (master prompt §16 rules 11–14).
sealed class ViewState<T> {
  const ViewState();
}

final class Loading<T> extends ViewState<T> {
  const Loading();
}

final class Empty<T> extends ViewState<T> {
  const Empty();
}

final class Offline<T> extends ViewState<T> {
  const Offline();
}

final class Failure<T> extends ViewState<T> {
  const Failure(this.message);
  final String message;
}

final class Content<T> extends ViewState<T> {
  const Content(this.data);
  final T data;
}

/// One shared widget for loading / empty / error / offline / content, so screens do not duplicate them.
class AsyncStateView<T> extends StatelessWidget {
  const AsyncStateView({
    super.key,
    required this.state,
    required this.builder,
    required this.emptyMessage,
    required this.offlineMessage,
    required this.retryLabel,
    this.onRetry,
  });

  final ViewState<T> state;
  final Widget Function(BuildContext context, T data) builder;
  final String emptyMessage;
  final String offlineMessage;
  final String retryLabel;
  final VoidCallback? onRetry;

  @override
  Widget build(BuildContext context) {
    return switch (state) {
      Loading() => const Center(
        child: CircularProgressIndicator(semanticsLabel: 'Loading'),
      ),
      Empty() => _Message(icon: Icons.inbox_outlined, text: emptyMessage),
      Offline() => _Message(
        icon: Icons.wifi_off,
        text: offlineMessage,
        retryLabel: retryLabel,
        onRetry: onRetry,
      ),
      Failure(:final message) => _Message(
        icon: Icons.error_outline,
        text: message,
        retryLabel: retryLabel,
        onRetry: onRetry,
      ),
      Content(:final data) => builder(context, data),
    };
  }
}

class _Message extends StatelessWidget {
  const _Message({
    required this.icon,
    required this.text,
    this.retryLabel,
    this.onRetry,
  });

  final IconData icon;
  final String text;
  final String? retryLabel;
  final VoidCallback? onRetry;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(AppSpacing.lg),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(icon, size: 40, color: AppColors.onSurfaceMuted),
            const SizedBox(height: AppSpacing.md),
            Text(
              text,
              textAlign: TextAlign.center,
              style: Theme.of(context).textTheme.bodyLarge,
            ),
            if (onRetry != null && retryLabel != null) ...[
              const SizedBox(height: AppSpacing.md),
              FilledButton(onPressed: onRetry, child: Text(retryLabel!)),
            ],
          ],
        ),
      ),
    );
  }
}
