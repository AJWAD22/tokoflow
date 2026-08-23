class Branch {
  const Branch({
    required this.id,
    required this.name,
    this.code,
    required this.isActive,
  });

  final int id;
  final String name;
  final String? code;
  final bool isActive;

  factory Branch.fromJson(Map<String, dynamic> json) => Branch(
    id: json['id'] as int,
    name: json['name'] as String,
    code: json['code'] as String?,
    isActive: json['is_active'] as bool? ?? true,
  );
}
