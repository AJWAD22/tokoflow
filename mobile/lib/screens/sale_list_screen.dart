import 'package:flutter/material.dart';

import '../core/formatters.dart';
import '../models/sale.dart';
import '../services/auth_service.dart';
import '../services/sale_service.dart';
import 'cashier_screen.dart';
import 'sale_detail_screen.dart';

class SaleListScreen extends StatefulWidget {
  const SaleListScreen({
    super.key,
    required this.authService,
    this.heldOnly = false,
  });

  final AuthService authService;
  final bool heldOnly;

  @override
  State<SaleListScreen> createState() => _SaleListScreenState();
}

class _SaleListScreenState extends State<SaleListScreen> {
  late final SaleService _service;
  final _searchController = TextEditingController();
  List<Sale> _sales = const [];
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _service = SaleService(widget.authService);
    _load();
  }

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final sales = await _service.getSales(
        status: widget.heldOnly ? 'held' : null,
        search: _searchController.text,
      );
      if (mounted) setState(() => _sales = sales);
    } catch (error) {
      if (mounted) setState(() => _error = error.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _open(Sale sale) async {
    if (sale.status == 'held' &&
        widget.authService.hasPermission('sales.create')) {
      await Navigator.of(context).push(
        MaterialPageRoute(
          builder: (_) =>
              CashierScreen(authService: widget.authService, initialSale: sale),
        ),
      );
      await _load();
      return;
    }

    if (sale.status == 'completed' || sale.status == 'voided') {
      if (mounted) {
        await Navigator.of(context).push(
          MaterialPageRoute(
            builder: (_) => SaleDetailScreen(
              authService: widget.authService,
              saleId: sale.id,
            ),
          ),
        );
      }
      await _load();
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(
          widget.heldOnly ? 'Transaksi Ditahan' : 'Riwayat Transaksi',
        ),
      ),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            TextField(
              controller: _searchController,
              decoration: InputDecoration(
                labelText: 'Cari nomor invoice',
                suffixIcon: IconButton(
                  onPressed: _load,
                  icon: const Icon(Icons.search),
                ),
              ),
              onSubmitted: (_) => _load(),
            ),
            const SizedBox(height: 12),
            if (_loading)
              const Center(child: CircularProgressIndicator())
            else if (_error != null)
              Text(_error!, textAlign: TextAlign.center)
            else if (_sales.isEmpty)
              const Text('Belum ada transaksi.', textAlign: TextAlign.center)
            else
              ..._sales.map(
                (sale) => Card(
                  child: ListTile(
                    onTap: () => _open(sale),
                    title: Text(sale.invoiceNumber),
                    subtitle: Text(
                      '${sale.itemsCount ?? sale.items.length} item • '
                      '${sale.cashierName ?? '-'}\n'
                      '${formatDateTime(sale.heldAt ?? sale.createdAt)}',
                    ),
                    trailing: Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      crossAxisAlignment: CrossAxisAlignment.end,
                      children: [
                        Text(formatRupiah(sale.grandTotal)),
                        Text(sale.status),
                      ],
                    ),
                  ),
                ),
              ),
          ],
        ),
      ),
    );
  }
}
