import 'product_unit.dart';

class CashierProduct {
  const CashierProduct({
    required this.id,
    required this.name,
    required this.type,
    required this.sellingPrice,
    required this.trackStock,
    this.sku,
    this.barcode,
    this.availableStock,
    this.unit,
  });

  final int id;
  final String name;
  final String type;
  final String sellingPrice;
  final bool trackStock;
  final String? sku;
  final String? barcode;
  final String? availableStock;
  final ProductUnit? unit;

  factory CashierProduct.fromJson(Map<String, dynamic> json) {
    return CashierProduct(
      id: json['id'] as int,
      name: json['name'] as String,
      type: json['type'] as String,
      sellingPrice: json['selling_price'].toString(),
      trackStock: json['track_stock'] as bool,
      sku: json['sku'] as String?,
      barcode: json['barcode'] as String?,
      availableStock: json['available_stock']?.toString(),
      unit: json['unit'] == null
          ? null
          : ProductUnit.fromJson(
              Map<String, dynamic>.from(json['unit'] as Map),
            ),
    );
  }
}
