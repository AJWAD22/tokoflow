import 'package:flutter/material.dart';

import '../core/formatters.dart';
import '../models/sale.dart';
import '../services/auth_service.dart';
import '../services/sale_service.dart';
import 'receipt_screen.dart';

class SaleDetailScreen extends StatefulWidget {
  const SaleDetailScreen({
    super.key,
    required this.authService,
    required this.saleId,
  });
  final AuthService authService;
  final int saleId;
  @override
  State<SaleDetailScreen> createState() => _SaleDetailScreenState();
}

class _SaleDetailScreenState extends State<SaleDetailScreen> {
  late final SaleService _service;
  Sale? _sale;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _service = SaleService(widget.authService);
    _load();
  }

  Future<void> _load() async {
    try {
      final sale = await _service.getSale(widget.saleId);
      if (mounted) setState(() => _sale = sale);
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(error.toString())));
      }
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _returnItem() async {
    final sale = _sale;
    if (sale == null || sale.items.isEmpty) return;
    var itemId = sale.items.first.id;
    var method = 'cash';
    var restock = true;
    final quantity = TextEditingController(text: '1');
    final reason = TextEditingController();
    final data = await showDialog<Map<String, dynamic>>(
      context: context,
      builder: (context) => StatefulBuilder(
        builder: (context, setState) {
          final selected = sale.items.firstWhere((item) => item.id == itemId);
          final requested = double.tryParse(quantity.text) ?? 0;
          final sold = double.tryParse(selected.quantity) ?? 1;
          final subtotal = double.tryParse(sale.subtotal) ?? 0;
          final grandTotal = double.tryParse(sale.grandTotal) ?? 0;
          final lineTotal = double.tryParse(selected.lineTotal) ?? 0;
          final estimate = selected.itemType == 'bonus' || subtotal == 0
              ? 0.0
              : lineTotal * (grandTotal / subtotal) * (requested / sold);
          return AlertDialog(
            title: const Text('Retur / Refund'),
            content: SingleChildScrollView(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  DropdownButtonFormField<int>(
                    initialValue: itemId,
                    isExpanded: true,
                    items: sale.items
                        .map(
                          (item) => DropdownMenuItem(
                            value: item.id,
                            child: Text(item.name),
                          ),
                        )
                        .toList(),
                    onChanged: (value) =>
                        setState(() => itemId = value ?? itemId),
                  ),
                  TextField(
                    controller: quantity,
                    keyboardType: const TextInputType.numberWithOptions(
                      decimal: true,
                    ),
                    decoration: const InputDecoration(labelText: 'Jumlah'),
                    onChanged: (_) => setState(() {}),
                  ),
                  Text(
                    'Perkiraan refund: ${formatRupiah(estimate.toString())}',
                  ),
                  SwitchListTile(
                    contentPadding: EdgeInsets.zero,
                    title: const Text('Kembali ke stok'),
                    value: restock,
                    onChanged: (value) => setState(() => restock = value),
                  ),
                  TextField(
                    controller: reason,
                    decoration: const InputDecoration(labelText: 'Alasan'),
                  ),
                  DropdownButtonFormField<String>(
                    initialValue: method,
                    decoration: const InputDecoration(
                      labelText: 'Metode refund',
                    ),
                    items: const [
                      DropdownMenuItem(value: 'cash', child: Text('Tunai')),
                      DropdownMenuItem(value: 'qris', child: Text('QRIS')),
                      DropdownMenuItem(
                        value: 'transfer',
                        child: Text('Transfer'),
                      ),
                      DropdownMenuItem(value: 'other', child: Text('Lainnya')),
                    ],
                    onChanged: (value) =>
                        setState(() => method = value ?? method),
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
                  'refund_method': method,
                  'reason': reason.text.trim(),
                  'items': [
                    {
                      'sale_item_id': itemId,
                      'quantity': quantity.text,
                      'restock': restock,
                    },
                  ],
                }),
                child: const Text('Konfirmasi'),
              ),
            ],
          );
        },
      ),
    );
    quantity.dispose();
    reason.dispose();
    if (data == null) return;
    try {
      final result = await _service.createReturn(sale.id, data);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              'Retur ${result['return_number']} berhasil, refund ${formatRupiah(result['total_refund'].toString())}',
            ),
          ),
        );
        await _load();
      }
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(error.toString())));
      }
    }
  }

  Future<void> _void() async {
    final controller = TextEditingController();
    final reason = await showDialog<String>(
      context: context,
      barrierDismissible: false,
      builder: (context) => AlertDialog(
        title: const Text('Void Transaksi?'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Text(
              'Seluruh stok akan dikembalikan. Tindakan ini tidak dapat dibatalkan.',
            ),
            TextField(
              controller: controller,
              decoration: const InputDecoration(labelText: 'Alasan wajib'),
            ),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context),
            child: const Text('Batal'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, controller.text.trim()),
            child: const Text('Void'),
          ),
        ],
      ),
    );
    controller.dispose();
    if (reason?.isEmpty != false || _sale == null) return;
    try {
      final sale = await _service.voidSale(_sale!.id, reason!);
      if (mounted) setState(() => _sale = sale);
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(error.toString())));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final sale = _sale;
    return Scaffold(
      appBar: AppBar(title: Text(sale?.invoiceNumber ?? 'Detail Transaksi')),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : sale == null
          ? const Center(child: Text('Transaksi tidak tersedia'))
          : ListView(
              padding: const EdgeInsets.all(16),
              children: [
                Text('Status: ${sale.status}'),
                Text('Total: ${formatRupiah(sale.grandTotal)}'),
                const Divider(),
                ...sale.items.map(
                  (item) => ListTile(
                    title: Text(item.name),
                    subtitle: Text(
                      '${formatQuantity(item.quantity)} x ${formatRupiah(item.unitPrice)}${item.itemType == 'bonus' ? ' • BONUS' : ''}',
                    ),
                    trailing: Text(formatRupiah(item.lineTotal)),
                  ),
                ),
                const SizedBox(height: 16),
                OutlinedButton(
                  onPressed: () => Navigator.push(
                    context,
                    MaterialPageRoute(
                      builder: (_) => ReceiptScreen(sale: sale),
                    ),
                  ),
                  child: const Text('Lihat Struk'),
                ),
                if (sale.status == 'completed' &&
                    widget.authService.hasPermission('sales.refund'))
                  FilledButton.tonal(
                    onPressed: _returnItem,
                    child: const Text('Retur / Refund'),
                  ),
                if (sale.status == 'completed' &&
                    widget.authService.hasPermission('sales.void'))
                  FilledButton.tonal(
                    onPressed: _void,
                    child: const Text('Void Transaksi'),
                  ),
              ],
            ),
    );
  }
}
