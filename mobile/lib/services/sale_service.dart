import '../models/cashier_product.dart';
import '../models/sale.dart';
import 'auth_service.dart';

class SaleService {
  const SaleService(this._authService);

  final AuthService _authService;

  Future<Sale> createSale() async {
    final response = await _authService.authorizedPost('/sales', {});
    return _sale(response);
  }

  Future<Sale> getSale(int id) async {
    final response = await _authService.authorizedGet('/sales/$id');
    return _sale(response);
  }

  Future<List<Sale>> getSales({String? status, String? search}) async {
    final params = <String>[];
    if (status != null) {
      params.add('status=${Uri.encodeQueryComponent(status)}');
    }
    if (search != null && search.trim().isNotEmpty) {
      params.add('search=${Uri.encodeQueryComponent(search.trim())}');
    }
    final query = params.isEmpty ? '' : '?${params.join('&')}';
    final response = await _authService.authorizedGet('/sales$query');
    final data = Map<String, dynamic>.from(response['data'] as Map);
    return (data['sales'] as List<dynamic>)
        .map((item) => Sale.fromJson(Map<String, dynamic>.from(item as Map)))
        .toList();
  }

  Future<List<CashierProduct>> searchProducts(String search) async {
    final query = search.trim().isEmpty
        ? ''
        : '?search=${Uri.encodeQueryComponent(search.trim())}';
    final response = await _authService.authorizedGet('/sales/products$query');
    final data = Map<String, dynamic>.from(response['data'] as Map);
    return (data['products'] as List<dynamic>)
        .map(
          (item) =>
              CashierProduct.fromJson(Map<String, dynamic>.from(item as Map)),
        )
        .toList();
  }

  Future<Sale> addProduct(int saleId, int productId) async {
    final response = await _authService.authorizedPost('/sales/$saleId/items', {
      'product_id': productId,
      'quantity': 1,
    });
    return _sale(response);
  }

  Future<Sale> addManualItem(
    int saleId, {
    required String name,
    required String quantity,
    required String unitPrice,
    String? note,
  }) async {
    final response = await _authService.authorizedPost('/sales/$saleId/items', {
      'name': name,
      'quantity': quantity,
      'unit_price': unitPrice,
      'note': note,
    });
    return _sale(response);
  }

  Future<Sale> updateItem(
    int saleId,
    int itemId, {
    required String quantity,
    String? unitPrice,
    String? note,
    String? discountType,
    String? discountValue,
  }) async {
    final body = <String, dynamic>{'quantity': quantity, 'note': note};
    if (unitPrice != null) body['unit_price'] = unitPrice;
    if (discountType != null && discountValue != null) {
      body['discount_type'] = discountType;
      body['discount_value'] = discountValue;
    }
    final response = await _authService.authorizedPut(
      '/sales/$saleId/items/$itemId',
      body,
    );
    return _sale(response);
  }

  Future<Sale> deleteItem(int saleId, int itemId) async {
    final response = await _authService.authorizedDelete(
      '/sales/$saleId/items/$itemId',
    );
    return _sale(response);
  }

  Future<Sale> hold(int saleId) async {
    final response = await _authService.authorizedPost(
      '/sales/$saleId/hold',
      {},
    );
    return _sale(response);
  }

  Future<Sale> discountSale(int saleId, String type, String value) async {
    final response = await _authService.authorizedPut(
      '/sales/$saleId/discount',
      {'discount_type': type, 'discount_value': value},
    );
    return _sale(response);
  }

  Future<Sale> addBonus(int saleId, int productId, String quantity) async {
    final response = await _authService.authorizedPost('/sales/$saleId/bonus', {
      'product_id': productId,
      'quantity': quantity,
    });
    return _sale(response);
  }

  Future<Sale> applyPromotions(int saleId) async {
    final response = await _authService.authorizedPost(
      '/sales/$saleId/apply-promotions',
      {},
    );
    return _sale(response);
  }

  Future<Map<String, dynamic>> createReturn(
    int saleId,
    Map<String, dynamic> data,
  ) async {
    final response = await _authService.authorizedPost(
      '/sales/$saleId/returns',
      data,
    );
    return Map<String, dynamic>.from(
      Map<String, dynamic>.from(response['data'] as Map)['return'] as Map,
    );
  }

  Future<Sale> voidSale(int saleId, String reason) async {
    final response = await _authService.authorizedPost('/sales/$saleId/void', {
      'reason': reason,
    });
    return _sale(response);
  }

  Future<Sale> resume(int saleId) async {
    final response = await _authService.authorizedPut('/sales/$saleId', {
      'status': 'draft',
    });
    return _sale(response);
  }

  Future<Sale> cancel(int saleId) async {
    final response = await _authService.authorizedPost(
      '/sales/$saleId/cancel',
      {},
    );
    return _sale(response);
  }

  Future<Sale> checkout(
    int saleId, {
    required String method,
    required String amount,
    String? reference,
  }) async {
    final response = await _authService.authorizedPost(
      '/sales/$saleId/checkout',
      {
        'payments': [
          {'method': method, 'amount': amount, 'reference': reference},
        ],
      },
    );
    return _sale(response);
  }

  Sale _sale(Map<String, dynamic> response) {
    final data = Map<String, dynamic>.from(response['data'] as Map);
    return Sale.fromJson(Map<String, dynamic>.from(data['sale'] as Map));
  }
}
