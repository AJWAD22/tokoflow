import 'product_category.dart';
import 'product_unit.dart';

class Product {
  const Product({
    required this.id,
    required this.name,
    required this.type,
    required this.costPrice,
    required this.sellingPrice,
    required this.trackStock,
    required this.isActive,
    this.category,
    this.unit,
    this.sku,
    this.barcode,
    this.minimumStock,
    this.description,
  });

  final int id;
  final String name;
  final String type;
  final String costPrice;
  final String sellingPrice;
  final bool trackStock;
  final bool isActive;
  final ProductCategory? category;
  final ProductUnit? unit;
  final String? sku;
  final String? barcode;
  final String? minimumStock;
  final String? description;

  bool get isService => type == 'service';

  factory Product.fromJson(Map<String, dynamic> json) {
    return Product(
      id: json['id'] as int,
      name: json['name'] as String,
      type: json['type'] as String,
      costPrice: json['cost_price'].toString(),
      sellingPrice: json['selling_price'].toString(),
      trackStock: json['track_stock'] as bool,
      isActive: json['is_active'] as bool,
      category: json['category'] == null
          ? null
          : ProductCategory.fromJson(
              Map<String, dynamic>.from(json['category'] as Map),
            ),
      unit: json['unit'] == null
          ? null
          : ProductUnit.fromJson(
              Map<String, dynamic>.from(json['unit'] as Map),
            ),
      sku: json['sku'] as String?,
      barcode: json['barcode'] as String?,
      minimumStock: json['minimum_stock']?.toString(),
      description: json['description'] as String?,
    );
  }
}
