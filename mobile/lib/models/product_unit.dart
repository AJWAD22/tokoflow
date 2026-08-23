class ProductUnit {
  const ProductUnit({required this.id, required this.name, this.abbreviation});

  final int id;
  final String name;
  final String? abbreviation;

  factory ProductUnit.fromJson(Map<String, dynamic> json) {
    return ProductUnit(
      id: json['id'] as int,
      name: json['name'] as String,
      abbreviation: json['abbreviation'] as String?,
    );
  }
}
