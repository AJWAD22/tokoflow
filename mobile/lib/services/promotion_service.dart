import '../models/promotion.dart';
import 'auth_service.dart';

class PromotionService {
  const PromotionService(this._authService);
  final AuthService _authService;

  Future<List<Promotion>> getPromotions() async {
    final response = await _authService.authorizedGet('/promotions');
    final data = Map<String, dynamic>.from(response['data'] as Map);
    return (data['promotions'] as List)
        .map(
          (item) => Promotion.fromJson(Map<String, dynamic>.from(item as Map)),
        )
        .toList();
  }

  Future<void> create(Map<String, dynamic> data) async =>
      _authService.authorizedPost('/promotions', data);
  Future<void> update(int id, Map<String, dynamic> data) async =>
      _authService.authorizedPut('/promotions/$id', data);
  Future<void> deactivate(int id) async =>
      _authService.authorizedDelete('/promotions/$id');
}
