class Business {
  const Business({
    required this.id,
    required this.name,
    this.businessType,
    this.phone,
    this.address,
  });

  final int id;
  final String name;
  final String? businessType;
  final String? phone;
  final String? address;

  factory Business.fromJson(Map<String, dynamic> json) {
    return Business(
      id: json['id'] as int,
      name: json['name'] as String,
      businessType: json['business_type'] as String?,
      phone: json['phone'] as String?,
      address: json['address'] as String?,
    );
  }
}
