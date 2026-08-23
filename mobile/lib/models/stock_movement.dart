class StockMovement {
  const StockMovement({
    required this.id,
    required this.type,
    required this.quantity,
    required this.quantityBefore,
    required this.quantityAfter,
    required this.userName,
    required this.createdAt,
    this.note,
  });

  final int id;
  final String type;
  final String quantity;
  final String quantityBefore;
  final String quantityAfter;
  final String userName;
  final DateTime createdAt;
  final String? note;

  String get typeLabel => switch (type) {
    'initial' => 'Stok Awal',
    'stock_in' => 'Stok Masuk',
    'stock_out' => 'Stok Keluar',
    'adjustment' => 'Penyesuaian',
    'damaged' => 'Rusak',
    'lost' => 'Hilang',
    'stock_opname' => 'Stock Opname',
    _ => type,
  };

  factory StockMovement.fromJson(Map<String, dynamic> json) {
    final user = Map<String, dynamic>.from(json['user'] as Map);
    return StockMovement(
      id: json['id'] as int,
      type: json['type'] as String,
      quantity: json['quantity'].toString(),
      quantityBefore: json['quantity_before'].toString(),
      quantityAfter: json['quantity_after'].toString(),
      userName: user['name'] as String,
      createdAt: DateTime.parse(json['created_at'] as String).toLocal(),
      note: json['note'] as String?,
    );
  }
}
