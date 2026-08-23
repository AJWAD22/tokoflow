import 'package:flutter/material.dart';

import '../core/formatters.dart';
import '../services/auth_service.dart';
import '../services/report_service.dart';

class ReportScreen extends StatefulWidget {
  const ReportScreen({super.key, required this.authService});
  final AuthService authService;

  @override
  State<ReportScreen> createState() => _ReportScreenState();
}

class _ReportScreenState extends State<ReportScreen> {
  late final ReportService _service = ReportService(widget.authService);
  String _type = 'sales';
  String _period = 'today';
  DateTime? _from;
  DateTime? _to;
  Map<String, dynamic>? _data;
  String? _error;
  bool _loading = true;

  Map<String, String> get _types => {
    'sales': 'Penjualan',
    'products': 'Produk',
    'inventory': 'Stok',
    'expenses': 'Pengeluaran',
    'returns': 'Retur',
    'payments': 'Metode Pembayaran',
    if (widget.authService.hasPermission('reports.profit')) 'profit': 'Laba',
  };

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final data = await _service.report(
        _type,
        period: _period,
        dateFrom: _from,
        dateTo: _to,
      );
      if (mounted) setState(() => _data = data);
    } catch (error) {
      if (mounted) setState(() => _error = error.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _customRange() async {
    final range = await showDateRangePicker(
      context: context,
      firstDate: DateTime(2020),
      lastDate: DateTime.now().add(const Duration(days: 1)),
      initialDateRange: _from == null
          ? null
          : DateTimeRange(start: _from!, end: _to ?? _from!),
    );
    if (range != null) {
      _from = range.start;
      _to = range.end;
      _period = 'custom';
      await _load();
    }
  }

  String _label(String key) =>
      const {
        'sales_total': 'Total Penjualan',
        'sales_count': 'Transaksi',
        'average_transaction': 'Rata-rata Transaksi',
        'total_discount': 'Diskon',
        'total_bonus_cost': 'Biaya Bonus',
        'total_refund': 'Refund',
        'gross_sales': 'Penjualan Kotor',
        'discounts': 'Diskon',
        'returns': 'Retur',
        'net_sales': 'Penjualan Bersih',
        'cost_of_goods': 'Harga Pokok (Snapshot)',
        'gross_profit': 'Laba Kotor / Perkiraan Laba',
        'expenses': 'Pengeluaran',
        'estimated_profit_after_expenses': 'Perkiraan Laba setelah Pengeluaran',
        'total_products': 'Total Produk',
        'tracked_products': 'Produk Dilacak',
        'low_stock_count': 'Stok Menipis',
        'out_of_stock_count': 'Stok Kosong',
        'inventory_value': 'Estimasi Nilai Stok',
        'total': 'Total',
        'return_count': 'Jumlah Retur',
      }[key] ??
      key.replaceAll('_', ' ');

  bool _isMoney(String key) =>
      key.contains('total') ||
      key.contains('sales') ||
      key.contains('profit') ||
      key.contains('cost') ||
      key == 'returns' ||
      key == 'discounts' ||
      key == 'expenses' ||
      key == 'inventory_value';

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Laporan')),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            DropdownButtonFormField<String>(
              initialValue: _type,
              decoration: const InputDecoration(labelText: 'Jenis laporan'),
              items: _types.entries
                  .map(
                    (entry) => DropdownMenuItem(
                      value: entry.key,
                      child: Text(entry.value),
                    ),
                  )
                  .toList(),
              onChanged: _loading
                  ? null
                  : (value) {
                      if (value != null) {
                        _type = value;
                        _load();
                      }
                    },
            ),
            const SizedBox(height: 12),
            Wrap(
              spacing: 8,
              children: [
                for (final choice in const {
                  'today': 'Hari Ini',
                  'week': '7 Hari',
                  'month': 'Bulan Ini',
                }.entries)
                  ChoiceChip(
                    label: Text(choice.value),
                    selected: _period == choice.key,
                    onSelected: (_) {
                      _period = choice.key;
                      _from = null;
                      _to = null;
                      _load();
                    },
                  ),
                ActionChip(
                  label: Text(
                    _period == 'custom' ? 'Custom dipilih' : 'Custom',
                  ),
                  onPressed: _customRange,
                ),
              ],
            ),
            const SizedBox(height: 20),
            if (_loading)
              const Center(child: CircularProgressIndicator())
            else if (_error != null)
              _StateMessage(message: _error!, action: _load)
            else if (_data == null || _data!.isEmpty)
              const _StateMessage(message: 'Belum ada data laporan.')
            else
              ..._data!.entries
                  .where(
                    (entry) =>
                        entry.value is! List &&
                        entry.value is! Map &&
                        ![
                          'date_from',
                          'date_to',
                          'definition',
                        ].contains(entry.key),
                  )
                  .map(
                    (entry) => Card(
                      child: ListTile(
                        title: Text(_label(entry.key)),
                        trailing: Text(
                          _isMoney(entry.key)
                              ? formatRupiah(entry.value.toString())
                              : entry.value.toString(),
                          style: Theme.of(context).textTheme.titleMedium,
                        ),
                      ),
                    ),
                  ),
            if (_data?['definition'] != null)
              Padding(
                padding: const EdgeInsets.all(12),
                child: Text(_data!['definition'].toString()),
              ),
            for (final entry
                in (_data?.entries ?? const <MapEntry<String, dynamic>>[])
                    .where((e) => e.value is List)) ...[
              const SizedBox(height: 12),
              Text(
                _label(entry.key),
                style: Theme.of(context).textTheme.titleMedium,
              ),
              if ((entry.value as List).isEmpty)
                const Padding(
                  padding: EdgeInsets.all(12),
                  child: Text('Belum ada data.'),
                ),
              for (final row in (entry.value as List).take(20))
                ListTile(
                  dense: true,
                  title: Text(
                    row is Map
                        ? (row['name'] ??
                                  row['date'] ??
                                  row['category'] ??
                                  row['method'] ??
                                  row['reason'] ??
                                  '-')
                              .toString()
                        : row.toString(),
                  ),
                  subtitle: row is Map
                      ? Text(
                          row.entries
                              .where(
                                (e) => ![
                                  'name',
                                  'date',
                                  'category',
                                  'method',
                                  'reason',
                                ].contains(e.key),
                              )
                              .map(
                                (e) =>
                                    '${_label(e.key.toString())}: ${e.value}',
                              )
                              .join(' • '),
                        )
                      : null,
                ),
            ],
          ],
        ),
      ),
    );
  }
}

class _StateMessage extends StatelessWidget {
  const _StateMessage({required this.message, this.action});
  final String message;
  final Future<void> Function()? action;
  @override
  Widget build(BuildContext context) => Center(
    child: Column(
      children: [
        Text(message, textAlign: TextAlign.center),
        if (action != null)
          TextButton(onPressed: action, child: const Text('Coba lagi')),
      ],
    ),
  );
}
