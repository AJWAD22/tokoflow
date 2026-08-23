import 'package:flutter/material.dart';

import '../core/app_router.dart';
import '../core/formatters.dart';
import '../models/product.dart';
import '../services/auth_service.dart';
import '../services/catalog_service.dart';
import '../widgets/app_states.dart';
import 'product_form_screen.dart';

class ProductListScreen extends StatefulWidget {
  const ProductListScreen({super.key, required this.authService});

  final AuthService authService;

  @override
  State<ProductListScreen> createState() => _ProductListScreenState();
}

class _ProductListScreenState extends State<ProductListScreen> {
  final _searchController = TextEditingController();
  late final CatalogService _service;
  List<Product> _products = const [];
  bool _isLoading = true;
  String? _errorMessage;

  @override
  void initState() {
    super.initState();
    _service = CatalogService(widget.authService);
    _loadProducts();
  }

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  Future<void> _loadProducts() async {
    setState(() {
      _isLoading = true;
      _errorMessage = null;
    });
    try {
      final products = await _service.getProducts(
        search: _searchController.text,
      );
      if (mounted) setState(() => _products = products);
    } catch (error) {
      if (mounted) setState(() => _errorMessage = error.toString());
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  Future<void> _openForm([Product? product]) async {
    final changed = await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        builder: (_) => ProductFormScreen(
          authService: widget.authService,
          product: product,
        ),
      ),
    );
    if (changed == true) await _loadProducts();
  }

  Future<void> _deactivate(Product product) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Nonaktifkan produk?'),
        content: Text(
          '${product.name} tidak akan tersedia untuk transaksi baru. Riwayat lama tetap aman.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Batal'),
          ),
          FilledButton(
            style: FilledButton.styleFrom(
              backgroundColor: Theme.of(context).colorScheme.error,
            ),
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Nonaktifkan'),
          ),
        ],
      ),
    );
    if (confirmed != true) return;
    try {
      await _service.deactivateProduct(product.id);
      await _loadProducts();
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(error.toString())));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final canCreate = widget.authService.hasPermission('products.create');
    final canEdit = widget.authService.hasPermission('products.edit');
    final canDelete = widget.authService.hasPermission('products.delete');

    return Scaffold(
      appBar: AppBar(
        title: const Text('Produk'),
        actions: [
          if (widget.authService.hasPermission('categories.view'))
            IconButton(
              tooltip: 'Kategori',
              onPressed: () =>
                  Navigator.of(context).pushNamed(AppRouter.categories),
              icon: const Icon(Icons.category_outlined),
            ),
          if (widget.authService.hasPermission('units.view'))
            IconButton(
              tooltip: 'Satuan',
              onPressed: () => Navigator.of(context).pushNamed(AppRouter.units),
              icon: const Icon(Icons.straighten_outlined),
            ),
        ],
      ),
      floatingActionButton: canCreate
          ? FloatingActionButton(
              onPressed: _isLoading ? null : () => _openForm(),
              child: const Icon(Icons.add),
            )
          : null,
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.all(16),
            child: TextField(
              controller: _searchController,
              textInputAction: TextInputAction.search,
              onSubmitted: (_) => _loadProducts(),
              decoration: InputDecoration(
                hintText: 'Cari nama, SKU, atau barcode',
                prefixIcon: const Icon(Icons.search),
                suffixIcon: IconButton(
                  onPressed: _loadProducts,
                  icon: const Icon(Icons.arrow_forward),
                ),
              ),
            ),
          ),
          Expanded(
            child: RefreshIndicator(
              onRefresh: _loadProducts,
              child: _buildBody(canEdit: canEdit, canDelete: canDelete),
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildBody({required bool canEdit, required bool canDelete}) {
    if (_isLoading) return const AppLoadingState(label: 'Memuat produk...');
    if (_errorMessage != null) {
      return ListView(
        children: [
          const SizedBox(height: 60),
          AppErrorState(message: _errorMessage!, onRetry: _loadProducts),
        ],
      );
    }
    if (_products.isEmpty) {
      return ListView(
        children: [
          const SizedBox(height: 48),
          AppEmptyState(
            icon: Icons.inventory_2_outlined,
            title: 'Belum ada produk',
            message:
                'Tambahkan produk pertama agar toko siap melakukan transaksi.',
            actionLabel: widget.authService.hasPermission('products.create')
                ? 'Tambah produk'
                : null,
            onAction: widget.authService.hasPermission('products.create')
                ? () => _openForm()
                : null,
          ),
        ],
      );
    }

    return ListView.separated(
      padding: const EdgeInsets.fromLTRB(16, 0, 16, 88),
      itemCount: _products.length,
      separatorBuilder: (_, _) => const Divider(),
      itemBuilder: (context, index) {
        final product = _products[index];
        return ListTile(
          leading: Icon(
            product.isService
                ? Icons.build_outlined
                : Icons.inventory_2_outlined,
          ),
          title: Text(product.name),
          subtitle: Text(
            '${product.sku ?? 'Tanpa SKU'} · ${formatRupiah(product.sellingPrice)}\n'
            '${product.isService ? 'Jasa' : 'Barang'} · '
            '${product.isActive ? 'Aktif' : 'Nonaktif'}',
          ),
          isThreeLine: true,
          onTap: canEdit ? () => _openForm(product) : null,
          trailing: canEdit || (canDelete && product.isActive)
              ? PopupMenuButton<String>(
                  onSelected: (value) {
                    if (value == 'edit') _openForm(product);
                    if (value == 'deactivate') _deactivate(product);
                  },
                  itemBuilder: (_) => [
                    if (canEdit)
                      const PopupMenuItem(value: 'edit', child: Text('Edit')),
                    if (canDelete && product.isActive)
                      const PopupMenuItem(
                        value: 'deactivate',
                        child: Text('Nonaktifkan'),
                      ),
                  ],
                )
              : null,
        );
      },
    );
  }
}
