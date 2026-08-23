import 'package:flutter/material.dart';

import '../models/product.dart';
import '../models/promotion.dart';
import '../services/auth_service.dart';
import '../services/catalog_service.dart';
import '../services/promotion_service.dart';

class PromotionScreen extends StatefulWidget {
  const PromotionScreen({super.key, required this.authService});
  final AuthService authService;
  @override
  State<PromotionScreen> createState() => _PromotionScreenState();
}

class _PromotionScreenState extends State<PromotionScreen> {
  late final PromotionService _service;
  List<Promotion> _items = const [];
  List<Product> _products = const [];
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _service = PromotionService(widget.authService);
    _load();
  }

  Future<void> _load() async {
    try {
      final results = await Future.wait([
        _service.getPromotions(),
        CatalogService(widget.authService).getProducts(),
      ]);
      if (mounted) {
        setState(() {
          _items = results[0] as List<Promotion>;
          _products = results[1] as List<Product>;
          _error = null;
        });
      }
    } catch (error) {
      if (mounted) setState(() => _error = error.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _form([Promotion? existing]) async {
    final name = TextEditingController(text: existing?.name ?? '');
    final value = TextEditingController(text: existing?.discountValue ?? '');
    final minimum = TextEditingController(text: existing?.minimumTotal ?? '0');
    final buy = TextEditingController(text: existing?.buyQuantity ?? '1');
    final bonus = TextEditingController(text: existing?.bonusQuantity ?? '1');
    var type = existing?.type ?? 'item_discount';
    var discountType = existing?.discountType ?? 'percent';
    int? productId =
        existing?.productId ?? (_products.isEmpty ? null : _products.first.id);
    int? bonusId =
        existing?.bonusProductId ??
        (_products.isEmpty ? null : _products.first.id);
    var active = existing?.isActive ?? true;
    final data = await showDialog<Map<String, dynamic>>(
      context: context,
      builder: (context) => StatefulBuilder(
        builder: (context, setState) => AlertDialog(
          title: Text(existing == null ? 'Tambah Promo' : 'Edit Promo'),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                TextField(
                  controller: name,
                  decoration: const InputDecoration(labelText: 'Nama'),
                ),
                DropdownButtonFormField<String>(
                  initialValue: type,
                  decoration: const InputDecoration(labelText: 'Tipe'),
                  items: const [
                    DropdownMenuItem(
                      value: 'item_discount',
                      child: Text('Diskon Item'),
                    ),
                    DropdownMenuItem(
                      value: 'transaction_discount',
                      child: Text('Diskon Transaksi'),
                    ),
                    DropdownMenuItem(
                      value: 'buy_x_get_y',
                      child: Text('Beli X Gratis Y'),
                    ),
                  ],
                  onChanged: (item) => setState(() => type = item!),
                ),
                if (type != 'transaction_discount')
                  DropdownButtonFormField<int>(
                    initialValue: productId,
                    decoration: const InputDecoration(labelText: 'Produk'),
                    items: _products
                        .map(
                          (item) => DropdownMenuItem(
                            value: item.id,
                            child: Text(item.name),
                          ),
                        )
                        .toList(),
                    onChanged: (item) => setState(() => productId = item),
                  ),
                if (type == 'buy_x_get_y') ...[
                  TextField(
                    controller: buy,
                    decoration: const InputDecoration(labelText: 'Jumlah beli'),
                  ),
                  DropdownButtonFormField<int>(
                    initialValue: bonusId,
                    decoration: const InputDecoration(
                      labelText: 'Produk bonus',
                    ),
                    items: _products
                        .map(
                          (item) => DropdownMenuItem(
                            value: item.id,
                            child: Text(item.name),
                          ),
                        )
                        .toList(),
                    onChanged: (item) => setState(() => bonusId = item),
                  ),
                  TextField(
                    controller: bonus,
                    decoration: const InputDecoration(
                      labelText: 'Jumlah bonus',
                    ),
                  ),
                ] else ...[
                  DropdownButtonFormField<String>(
                    initialValue: discountType,
                    items: const [
                      DropdownMenuItem(value: 'percent', child: Text('Persen')),
                      DropdownMenuItem(value: 'amount', child: Text('Nominal')),
                    ],
                    onChanged: (item) => setState(() => discountType = item!),
                  ),
                  TextField(
                    controller: value,
                    decoration: const InputDecoration(
                      labelText: 'Nilai diskon',
                    ),
                  ),
                  if (type == 'transaction_discount')
                    TextField(
                      controller: minimum,
                      decoration: const InputDecoration(
                        labelText: 'Minimum belanja',
                      ),
                    ),
                ],
                SwitchListTile(
                  contentPadding: EdgeInsets.zero,
                  title: const Text('Aktif'),
                  value: active,
                  onChanged: (item) => setState(() => active = item),
                ),
              ],
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(context),
              child: const Text('Batal'),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(context, {
                'name': name.text.trim(),
                'type': type,
                'product_id': type == 'transaction_discount' ? null : productId,
                'buy_quantity': type == 'buy_x_get_y' ? buy.text : null,
                'bonus_product_id': type == 'buy_x_get_y' ? bonusId : null,
                'bonus_quantity': type == 'buy_x_get_y' ? bonus.text : null,
                'discount_type': type == 'buy_x_get_y' ? null : discountType,
                'discount_value': type == 'buy_x_get_y' ? null : value.text,
                'minimum_total': type == 'transaction_discount'
                    ? minimum.text
                    : null,
                'starts_at': null,
                'ends_at': null,
                'is_active': active,
              }),
              child: const Text('Simpan'),
            ),
          ],
        ),
      ),
    );
    for (final controller in [name, value, minimum, buy, bonus]) {
      controller.dispose();
    }
    if (data == null) return;
    try {
      existing == null
          ? await _service.create(data)
          : await _service.update(existing.id, data);
      await _load();
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(error.toString())));
      }
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Promo')),
    floatingActionButton: FloatingActionButton(
      onPressed: _products.isEmpty ? null : () => _form(),
      child: const Icon(Icons.add),
    ),
    body: _loading
        ? const Center(child: CircularProgressIndicator())
        : _error != null
        ? Center(child: Text(_error!))
        : RefreshIndicator(
            onRefresh: _load,
            child: ListView(
              padding: const EdgeInsets.all(16),
              children: _items
                  .map(
                    (item) => Card(
                      child: ListTile(
                        onTap: () => _form(item),
                        title: Text(item.name),
                        subtitle: Text(item.type),
                        trailing: item.isActive
                            ? const Icon(
                                Icons.check_circle,
                                color: Colors.green,
                              )
                            : const Text('Nonaktif'),
                      ),
                    ),
                  )
                  .toList(),
            ),
          ),
  );
}
