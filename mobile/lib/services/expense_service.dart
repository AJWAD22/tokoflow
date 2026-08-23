import '../models/expense.dart';
import 'auth_service.dart';

class ExpenseService {
  const ExpenseService(this._authService);
  final AuthService _authService;

  Future<List<Expense>> getExpenses() async {
    final response = await _authService.authorizedGet('/expenses');
    final data = Map<String, dynamic>.from(response['data'] as Map);
    return (data['expenses'] as List)
        .map((item) => Expense.fromJson(Map<String, dynamic>.from(item as Map)))
        .toList();
  }

  Future<List<ExpenseCategory>> getCategories() async {
    final response = await _authService.authorizedGet('/expense-categories');
    final data = Map<String, dynamic>.from(response['data'] as Map);
    return (data['categories'] as List)
        .map(
          (item) =>
              ExpenseCategory.fromJson(Map<String, dynamic>.from(item as Map)),
        )
        .toList();
  }

  Future<void> create(Map<String, dynamic> data) async =>
      _authService.authorizedPost('/expenses', data);
  Future<void> update(int id, Map<String, dynamic> data) async =>
      _authService.authorizedPut('/expenses/$id', data);
  Future<void> delete(int id) async =>
      _authService.authorizedDelete('/expenses/$id');
  Future<void> createCategory(String name) async =>
      _authService.authorizedPost('/expense-categories', {'name': name});
}
