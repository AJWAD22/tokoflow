import 'product_unit.dart';

class InventoryItem {
  const InventoryItem({
    required this.productId,
    required this.productName,
    required this.quantity,
    required this.lowStock,
    required this.isActive,
    this.sku,
    this.barcode,
    this.unit,
    this.minimumStock,
  });

  final int productId;
  final String productName;
  final String quantity;
  final bool lowStock;
  final bool isActive;
  final String? sku;
  final String? barcode;
  final ProductUnit? unit;
  final String? minimumStock;

  String get unitLabel => unit?.abbreviation ?? unit?.name ?? '';

  factory InventoryItem.fromJson(Map<String, dynamic> json) {
    final product = Map<String, dynamic>.from(json['product'] as Map);
    return InventoryItem(
      productId: product['id'] as int,
      productName: product['name'] as String,
      quantity: json['quantity'].toString(),
      lowStock: json['low_stock'] as bool,
      isActive: product['is_active'] as bool,
      sku: product['sku'] as String?,
      barcode: product['barcode'] as String?,
      unit: json['unit'] == null
          ? null
          : ProductUnit.fromJson(
              Map<String, dynamic>.from(json['unit'] as Map),
            ),
      minimumStock: json['minimum_stock']?.toString(),
    );
  }
}
