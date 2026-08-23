import '../models/business_role.dart';
import '../models/employee.dart';
import '../models/branch.dart';
import 'auth_service.dart';

class ManagementService {
  const ManagementService(this._authService);

  final AuthService _authService;

  Future<List<Employee>> getEmployees() async {
    final response = await _authService.authorizedGet('/employees');
    final data = Map<String, dynamic>.from(response['data'] as Map);
    return (data['employees'] as List<dynamic>)
        .map(
          (item) => Employee.fromJson(Map<String, dynamic>.from(item as Map)),
        )
        .toList();
  }

  Future<void> createEmployee({
    required String name,
    required String email,
    required String password,
    required int roleId,
    required int branchId,
  }) async {
    await _authService.authorizedPost('/employees', {
      'name': name,
      'email': email,
      'password': password,
      'role_id': roleId,
      'branch_id': branchId,
    });
  }

  Future<void> updateEmployee({
    required int id,
    required String name,
    required String email,
    required int roleId,
    required bool isActive,
    required int branchId,
  }) async {
    await _authService.authorizedPut('/employees/$id', {
      'name': name,
      'email': email,
      'role_id': roleId,
      'is_active': isActive,
      'branch_id': branchId,
    });
  }

  Future<void> deactivateEmployee(int id) async {
    await _authService.authorizedDelete('/employees/$id');
  }

  Future<List<BusinessRole>> getRoles() async {
    final response = await _authService.authorizedGet('/roles');
    final data = Map<String, dynamic>.from(response['data'] as Map);
    return (data['roles'] as List<dynamic>)
        .map(
          (item) =>
              BusinessRole.fromJson(Map<String, dynamic>.from(item as Map)),
        )
        .toList();
  }

  Future<List<Branch>> getBranches() async {
    final response = await _authService.authorizedGet('/branches');
    final data = Map<String, dynamic>.from(response['data'] as Map);
    return (data['branches'] as List<dynamic>)
        .map((item) => Branch.fromJson(Map<String, dynamic>.from(item as Map)))
        .where((branch) => branch.isActive)
        .toList();
  }

  Future<void> createRole({
    required String name,
    String? description,
    required List<String> permissions,
  }) async {
    await _authService.authorizedPost('/roles', {
      'name': name,
      'description': description,
      'permissions': permissions,
    });
  }

  Future<void> updateRole({
    required int id,
    required String name,
    String? description,
    required List<String> permissions,
  }) async {
    await _authService.authorizedPut('/roles/$id', {
      'name': name,
      'description': description,
      'permissions': permissions,
    });
  }

  Future<void> deleteRole(int id) async {
    await _authService.authorizedDelete('/roles/$id');
  }

  Future<List<String>> getPermissions() async {
    final response = await _authService.authorizedGet('/permissions');
    final data = Map<String, dynamic>.from(response['data'] as Map);
    return (data['permissions'] as List<dynamic>).cast<String>();
  }
}
