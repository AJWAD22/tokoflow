import 'business_role.dart';
import 'branch.dart';

class Employee {
  const Employee({
    required this.id,
    required this.name,
    required this.email,
    required this.isActive,
    required this.role,
    this.branch,
  });

  final int id;
  final String name;
  final String email;
  final bool isActive;
  final BusinessRole role;
  final Branch? branch;

  factory Employee.fromJson(Map<String, dynamic> json) {
    return Employee(
      id: json['id'] as int,
      name: json['name'] as String,
      email: json['email'] as String,
      isActive: json['is_active'] as bool,
      role: BusinessRole.fromJson(
        Map<String, dynamic>.from(json['role'] as Map),
      ),
      branch: json['branch'] == null
          ? null
          : Branch.fromJson(Map<String, dynamic>.from(json['branch'] as Map)),
    );
  }
}
