class BusinessRole {
  const BusinessRole({
    required this.id,
    required this.name,
    this.description,
    this.permissions = const [],
  });

  final int id;
  final String name;
  final String? description;
  final List<String> permissions;

  factory BusinessRole.fromJson(Map<String, dynamic> json) {
    return BusinessRole(
      id: json['id'] as int,
      name: json['name'] as String,
      description: json['description'] as String?,
      permissions: (json['permissions'] as List<dynamic>? ?? []).cast<String>(),
    );
  }
}
