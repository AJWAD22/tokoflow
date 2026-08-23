class Sale {
  const Sale({
    required this.id,
    required this.invoiceNumber,
    required this.status,
    required this.subtotal,
    required this.grandTotal,
    required this.discountTotal,
    required this.paidAmount,
    required this.changeAmount,
    required this.paymentStatus,
    required this.createdAt,
    required this.items,
    required this.payments,
    this.note,
    this.heldAt,
    this.completedAt,
    this.cashierName,
    this.businessName,
    this.businessAddress,
    this.itemsCount,
    this.promotionName,
  });

  final int id;
  final String invoiceNumber;
  final String status;
  final String subtotal;
  final String grandTotal;
  final String discountTotal;
  final String paidAmount;
  final String changeAmount;
  final String paymentStatus;
  final DateTime createdAt;
  final List<SaleItem> items;
  final List<SalePayment> payments;
  final String? note;
  final DateTime? heldAt;
  final DateTime? completedAt;
  final String? cashierName;
  final String? businessName;
  final String? businessAddress;
  final int? itemsCount;
  final String? promotionName;

  bool get isEditable => status == 'draft' || status == 'held';

  factory Sale.fromJson(Map<String, dynamic> json) {
    final user = json['user'] == null
        ? null
        : Map<String, dynamic>.from(json['user'] as Map);
    final business = json['business'] == null
        ? null
        : Map<String, dynamic>.from(json['business'] as Map);
    return Sale(
      id: json['id'] as int,
      invoiceNumber: json['invoice_number'] as String,
      status: json['status'] as String,
      subtotal: json['subtotal'].toString(),
      grandTotal: json['grand_total'].toString(),
      discountTotal: json['discount_total'].toString(),
      paidAmount: json['paid_amount'].toString(),
      changeAmount: json['change_amount'].toString(),
      paymentStatus: json['payment_status'] as String,
      createdAt: DateTime.parse(json['created_at'] as String).toLocal(),
      items: (json['items'] as List<dynamic>? ?? [])
          .map(
            (item) => SaleItem.fromJson(Map<String, dynamic>.from(item as Map)),
          )
          .toList(),
      payments: (json['payments'] as List<dynamic>? ?? [])
          .map(
            (item) =>
                SalePayment.fromJson(Map<String, dynamic>.from(item as Map)),
          )
          .toList(),
      note: json['note'] as String?,
      heldAt: _date(json['held_at']),
      completedAt: _date(json['completed_at']),
      cashierName: user?['name'] as String?,
      businessName: business?['name'] as String?,
      businessAddress: business?['address'] as String?,
      itemsCount: json['items_count'] as int?,
      promotionName: json['promotion'] == null
          ? null
          : Map<String, dynamic>.from(json['promotion'] as Map)['name']
                as String?,
    );
  }

  static DateTime? _date(dynamic value) =>
      value == null ? null : DateTime.parse(value as String).toLocal();
}

class SaleItem {
  const SaleItem({
    required this.id,
    required this.itemType,
    required this.name,
    required this.quantity,
    required this.unitPrice,
    required this.lineTotal,
    required this.discountAmount,
    this.productId,
    this.sku,
    this.note,
  });

  final int id;
  final int? productId;
  final String itemType;
  final String name;
  final String? sku;
  final String quantity;
  final String unitPrice;
  final String lineTotal;
  final String discountAmount;
  final String? note;

  factory SaleItem.fromJson(Map<String, dynamic> json) {
    return SaleItem(
      id: json['id'] as int,
      productId: json['product_id'] as int?,
      itemType: json['item_type'] as String,
      name: json['name'] as String,
      sku: json['sku'] as String?,
      quantity: json['quantity'].toString(),
      unitPrice: json['unit_price'].toString(),
      lineTotal: json['line_total'].toString(),
      discountAmount: json['discount_amount'].toString(),
      note: json['note'] as String?,
    );
  }
}

class SalePayment {
  const SalePayment({
    required this.id,
    required this.method,
    required this.amount,
    this.reference,
  });

  final int id;
  final String method;
  final String amount;
  final String? reference;

  factory SalePayment.fromJson(Map<String, dynamic> json) {
    return SalePayment(
      id: json['id'] as int,
      method: json['method'] as String,
      amount: json['amount'].toString(),
      reference: json['reference'] as String?,
    );
  }
}
