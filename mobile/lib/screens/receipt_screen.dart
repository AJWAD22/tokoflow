import 'package:flutter/material.dart';

import '../core/formatters.dart';
import '../models/sale.dart';

class ReceiptScreen extends StatelessWidget {
  const ReceiptScreen({super.key, required this.sale});

  final Sale sale;

  @override
  Widget build(BuildContext context) {
    final payment = sale.payments.isEmpty ? null : sale.payments.first;
    return Scaffold(
      appBar: AppBar(title: const Text('Struk')),
      body: ListView(
        padding: const EdgeInsets.all(24),
        children: [
          Text(
            'TokoFlow',
            textAlign: TextAlign.center,
            style: Theme.of(context).textTheme.headlineMedium,
          ),
          Text(
            sale.businessName ?? '-',
            textAlign: TextAlign.center,
            style: Theme.of(context).textTheme.titleLarge,
          ),
          if (sale.businessAddress?.isNotEmpty == true)
            Text(sale.businessAddress!, textAlign: TextAlign.center),
          const Divider(height: 32),
          Text(sale.invoiceNumber),
          Text(formatDateTime(sale.completedAt ?? sale.createdAt)),
          Text('Kasir: ${sale.cashierName ?? '-'}'),
          const Divider(height: 32),
          ...sale.items.map(
            (item) => Padding(
              padding: const EdgeInsets.only(bottom: 12),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(item.name),
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Text(
                        '${formatQuantity(item.quantity)} x '
                        '${formatRupiah(item.unitPrice)}',
                      ),
                      Text(formatRupiah(item.lineTotal)),
                    ],
                  ),
                ],
              ),
            ),
          ),
          const Divider(),
          _totalRow('Subtotal', sale.subtotal),
          _totalRow('Total', sale.grandTotal, bold: true),
          if (payment != null)
            _totalRow(_paymentLabel(payment.method), payment.amount),
          _totalRow('Kembali', sale.changeAmount),
          const SizedBox(height: 32),
          const Text('Terima kasih', textAlign: TextAlign.center),
        ],
      ),
    );
  }

  Widget _totalRow(String label, String value, {bool bold = false}) {
    final style = TextStyle(fontWeight: bold ? FontWeight.bold : null);
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(label, style: style),
          Text(formatRupiah(value), style: style),
        ],
      ),
    );
  }

  String _paymentLabel(String method) => switch (method) {
    'cash' => 'Tunai',
    'qris' => 'QRIS',
    'transfer' => 'Transfer',
    _ => method,
  };
}
