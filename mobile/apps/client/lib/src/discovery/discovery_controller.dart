import 'dart:async';

import 'package:api_client/api_client.dart';
import 'package:app_core/app_core.dart';
import 'package:design_system/design_system.dart';
import 'package:material_ui/material_ui.dart';

class DiscoveryController extends ChangeNotifier {
  DiscoveryController(this._api);

  final DiscoveryApi _api;

  ProfessionalQuery query = const ProfessionalQuery();
  ViewState<List<ProfessionalProfile>> state = const Loading();
  List<CodeName> categories = const [];
  bool hasMore = false;
  bool loadingMore = false;

  int _page = 1;
  int _generation = 0;
  Timer? _debounce;

  Future<void> start() async {
    unawaited(_loadCategories());
    await reload();
  }

  Future<void> _loadCategories() async {
    try {
      categories = await _api.categories();
      notifyListeners();
    } on Exception {
      // Filters are optional; the list still works without them.
    }
  }

  void search(String text) {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 400), () {
      update(query.copyWith(text: () => text));
    });
  }

  void update(ProfessionalQuery next) {
    query = next;
    unawaited(reload());
  }

  Future<void> reload() async {
    final gen = ++_generation;
    state = const Loading();
    notifyListeners();
    try {
      final page = await _api.search(query);
      if (gen != _generation) return; // a newer search replaced this one
      _page = 1;
      hasMore = page.hasMore;
      state = page.items.isEmpty ? const Empty() : Content(page.items);
    } on Exception catch (e) {
      if (gen != _generation) return;
      state = stateForError(e);
    }
    notifyListeners();
  }

  Future<void> loadMore() async {
    final current = state;
    if (loadingMore ||
        !hasMore ||
        current is! Content<List<ProfessionalProfile>>) {
      return;
    }
    final gen = _generation;
    loadingMore = true;
    notifyListeners();
    try {
      final page = await _api.search(query, page: _page + 1);
      if (gen != _generation) return;
      _page = page.page;
      hasMore = page.hasMore;
      state = Content([...current.data, ...page.items]);
    } on Exception {
      // Keep what is shown; the button stays so the user can try again.
    } finally {
      loadingMore = false;
      notifyListeners();
    }
  }

  @override
  void dispose() {
    _debounce?.cancel();
    super.dispose();
  }
}
