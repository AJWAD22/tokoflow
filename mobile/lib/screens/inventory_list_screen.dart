import 'package:flutter/material.dart';

import '../models/inventory_item.dart';
import '../services/auth_service.dart';
import '../services/inventory_service.dart';
import 'inventory_detail_screen.dart';

class InventoryListScreen extends StatefulWidget {
  const InventoryListScreen({super.key, required this.authService});

  final AuthService authService;

  @override
  State<InventoryListScreen> createState() => _InventoryListScreenState();
}

class _InventoryListScreenState extends State<InventoryListScreen> {
  final _searchController = TextEditingController();
  late final InventoryService _service;
  List<InventoryItem> _items = const [];
  bool _lowStockOnly = false;
  bool _isLoading = true;
  String? _errorMessage;

  @override
  void initState() {
    super.initState();
    _service = InventoryService(widget.authService);
    _loadInventory();
  }

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  Future<void> _loadInventory() async {
    setState(() {
      _isLoading = true;
      _errorMessage = null;
    });

    try {
      final items = await _service.getInventory(
        search: _searchController.text,
        lowStock: _lowStockOnly,
      );
      if (mounted) setState(() => _items = items);
    } catch (error) {
      if (mounted) setState(() => _errorMessage = error.toString());
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  Future<void> _openDetail(InventoryItem item) async {
    await Navigator.of(context).push<void>(
      MaterialPageRoute(
        builder: (_) => InventoryDetailScreen(
          authService: widget.authService,
          initialItem: item,
        ),
      ),
    );
    await _loadInventory();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Stok')),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 8),
            child: TextField(
              controller: _searchController,
              textInputAction: TextInputAction.search,
              onSubmitted: (_) => _loadInventory(),
              decoration: InputDecoration(
                hintText: 'Cari nama, SKU, atau barcode',
                prefixIcon: const Icon(Icons.search),
                suffixIcon: IconButton(
                  onPressed: _loadInventory,
                  icon: const Icon(Icons.arrow_forward),
                ),
              ),
            ),
          ),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16),
            child: Align(
              alignment: Alignment.centerLeft,
              child: FilterChip(
                label: const Text('Stok menipis'),
                selected: _lowStockOnly,
                onSelected: (selected) {
                  setState(() => _lowStockOnly = selected);
                  _loadInventory();
                },
              ),
            ),
          ),
          const SizedBox(height: 8),
          Expanded(
            child: RefreshIndicator(
              onRefresh: _loadInventory,
              child: _buildBody(),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildBody() {
    if (_isLoading) return const Center(child: CircularProgressIndicator());
    if (_errorMessage != null) {
      return ListView(
        children: [
          const SizedBox(height: 100),
          Text(_errorMessage!, textAlign: TextAlign.center),
          TextButton(onPressed: _loadInventory, child: const Text('Coba lagi')),
        ],
      );
    }
    if (_items.isEmpty) {
      return ListView(
        children: const [
          SizedBox(height: 100),
          Text(
            'Belum ada barang yang melacak stok.',
            textAlign: TextAlign.center,
          ),
        ],
      );
    }

    return ListView.separated(
      padding: const EdgeInsets.fromLTRB(16, 0, 16, 24),
      itemCount: _items.length,
      separatorBuilder: (_, _) => const Divider(),
      itemBuilder: (context, index) {
        final item = _items[index];
        final unit = item.unitLabel.isEmpty ? '' : ' ${item.unitLabel}';
        final minimum = item.minimumStock == null
            ? 'Minimum tidak diatur'
            : 'Minimum ${item.minimumStock}$unit';
        return ListTile(
          leading: Icon(
            item.lowStock
                ? Icons.warning_amber_rounded
                : Icons.inventory_outlined,
            color: item.lowStock ? Theme.of(context).colorScheme.error : null,
          ),
          title: Text(item.productName),
          subtitle: Text(
            '${item.quantity}$unit\n$minimum • '
            '${item.lowStock ? 'Stok Menipis' : 'Aman'}',
          ),
          isThreeLine: true,
          onTap: () => _openDetail(item),
        );
      },
    );
  }
}
