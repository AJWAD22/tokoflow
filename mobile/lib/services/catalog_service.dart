import '../models/product.dart';
import '../models/product_category.dart';
import '../models/product_unit.dart';
import 'auth_service.dart';

class CatalogService {
  const CatalogService(this._authService);

  final AuthService _authService;

  Future<List<Product>> getProducts({String? search}) async {
    final query = search == null || search.trim().isEmpty
        ? ''
        : '?search=${Uri.encodeQueryComponent(search.trim())}';
    final response = await _authService.authorizedGet('/products$query');
    final data = Map<String, dynamic>.from(response['data'] as Map);
    return (data['products'] as List<dynamic>)
        .map((item) => Product.fromJson(Map<String, dynamic>.from(item as Map)))
        .toList();
  }

  Future<void> createProduct(Map<String, dynamic> data) async {
    await _authService.authorizedPost('/products', data);
  }

  Future<void> updateProduct(int id, Map<String, dynamic> data) async {
    await _authService.authorizedPut('/products/$id', data);
  }

  Future<void> deactivateProduct(int id) async {
    await _authService.authorizedDelete('/products/$id');
  }

  Future<List<ProductCategory>> getCategories() async {
    final response = await _authService.authorizedGet('/categories');
    final data = Map<String, dynamic>.from(response['data'] as Map);
    return (data['categories'] as List<dynamic>)
        .map(
          (item) =>
              ProductCategory.fromJson(Map<String, dynamic>.from(item as Map)),
        )
        .toList();
  }

  Future<void> createCategory(String name) async {
    await _authService.authorizedPost('/categories', {'name': name});
  }

  Future<void> updateCategory(int id, String name) async {
    await _authService.authorizedPut('/categories/$id', {'name': name});
  }

  Future<void> deleteCategory(int id) async {
    await _authService.authorizedDelete('/categories/$id');
  }

  Future<List<ProductUnit>> getUnits() async {
    final response = await _authService.authorizedGet('/units');
    final data = Map<String, dynamic>.from(response['data'] as Map);
    return (data['units'] as List<dynamic>)
        .map(
          (item) =>
              ProductUnit.fromJson(Map<String, dynamic>.from(item as Map)),
        )
        .toList();
  }

  Future<void> createUnit(String name, String? abbreviation) async {
    await _authService.authorizedPost('/units', {
      'name': name,
      'abbreviation': abbreviation,
    });
  }

  Future<void> updateUnit(int id, String name, String? abbreviation) async {
    await _authService.authorizedPut('/units/$id', {
      'name': name,
      'abbreviation': abbreviation,
    });
  }

  Future<void> deleteUnit(int id) async {
    await _authService.authorizedDelete('/units/$id');
  }
}
