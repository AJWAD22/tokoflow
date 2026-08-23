import '../models/inventory_item.dart';
import '../models/stock_movement.dart';
import 'auth_service.dart';

class InventoryService {
  const InventoryService(this._authService);

  final AuthService _authService;

  Future<List<InventoryItem>> getInventory({
    String? search,
    bool lowStock = false,
  }) async {
    final query = <String, String>{};
    if (search != null && search.trim().isNotEmpty) {
      query['search'] = search.trim();
    }
    if (lowStock) query['low_stock'] = '1';
    final queryString = query.isEmpty
        ? ''
        : '?${Uri(queryParameters: query).query}';
    final response = await _authService.authorizedGet('/inventory$queryString');
    final data = Map<String, dynamic>.from(response['data'] as Map);

    return (data['inventory'] as List<dynamic>)
        .map(
          (item) =>
              InventoryItem.fromJson(Map<String, dynamic>.from(item as Map)),
        )
        .toList();
  }

  Future<InventoryItem> getDetail(int productId) async {
    final response = await _authService.authorizedGet('/inventory/$productId');
    final data = Map<String, dynamic>.from(response['data'] as Map);
    return InventoryItem.fromJson(
      Map<String, dynamic>.from(data['inventory'] as Map),
    );
  }

  Future<List<StockMovement>> getMovements(int productId) async {
    final response = await _authService.authorizedGet(
      '/inventory/$productId/movements',
    );
    final data = Map<String, dynamic>.from(response['data'] as Map);
    return (data['movements'] as List<dynamic>)
        .map(
          (item) =>
              StockMovement.fromJson(Map<String, dynamic>.from(item as Map)),
        )
        .toList();
  }

  Future<void> stockIn(int productId, String quantity, String? note) {
    return _change(productId, 'stock-in', 'quantity', quantity, note);
  }

  Future<void> stockOut(int productId, String quantity, String? note) {
    return _change(productId, 'stock-out', 'quantity', quantity, note);
  }

  Future<void> damaged(int productId, String quantity, String? note) {
    return _change(productId, 'damaged', 'quantity', quantity, note);
  }

  Future<void> lost(int productId, String quantity, String? note) {
    return _change(productId, 'lost', 'quantity', quantity, note);
  }

  Future<void> adjust(int productId, String quantity, String? note) {
    return _change(productId, 'adjust', 'quantity', quantity, note);
  }

  Future<void> opname(int productId, String quantity, String? note) {
    return _change(productId, 'opname', 'actual_quantity', quantity, note);
  }

  Future<void> _change(
    int productId,
    String action,
    String quantityKey,
    String quantity,
    String? note,
  ) async {
    await _authService.authorizedPost('/inventory/$productId/$action', {
      quantityKey: quantity.replaceAll(',', '.'),
      'note': note,
    });
  }
}
