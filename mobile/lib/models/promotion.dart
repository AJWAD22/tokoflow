class Promotion {
  const Promotion({
    required this.id,
    required this.name,
    required this.type,
    required this.isActive,
    this.productId,
    this.bonusProductId,
    this.buyQuantity,
    this.bonusQuantity,
    this.discountType,
    this.discountValue,
    this.minimumTotal,
  });

  final int id;
  final String name;
  final String type;
  final bool isActive;
  final int? productId;
  final int? bonusProductId;
  final String? buyQuantity;
  final String? bonusQuantity;
  final String? discountType;
  final String? discountValue;
  final String? minimumTotal;

  factory Promotion.fromJson(Map<String, dynamic> json) => Promotion(
    id: json['id'] as int,
    name: json['name'] as String,
    type: json['type'] as String,
    isActive: json['is_active'] as bool,
    productId: json['product_id'] as int?,
    bonusProductId: json['bonus_product_id'] as int?,
    buyQuantity: json['buy_quantity']?.toString(),
    bonusQuantity: json['bonus_quantity']?.toString(),
    discountType: json['discount_type'] as String?,
    discountValue: json['discount_value']?.toString(),
    minimumTotal: json['minimum_total']?.toString(),
  );
}
