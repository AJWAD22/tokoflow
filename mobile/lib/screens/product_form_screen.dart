import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../models/product.dart';
import '../models/product_category.dart';
import '../models/product_unit.dart';
import '../services/auth_service.dart';
import '../services/catalog_service.dart';

class ProductFormScreen extends StatefulWidget {
  const ProductFormScreen({super.key, required this.authService, this.product});

  final AuthService authService;
  final Product? product;

  @override
  State<ProductFormScreen> createState() => _ProductFormScreenState();
}

class _ProductFormScreenState extends State<ProductFormScreen> {
  final _formKey = GlobalKey<FormState>();
  late final CatalogService _service;
  late final TextEditingController _nameController;
  late final TextEditingController _skuController;
  late final TextEditingController _barcodeController;
  late final TextEditingController _costPriceController;
  late final TextEditingController _sellingPriceController;
  late final TextEditingController _minimumStockController;
  late final TextEditingController _descriptionController;
  List<ProductCategory> _categories = const [];
  List<ProductUnit> _units = const [];
  int? _categoryId;
  int? _unitId;
  String _type = 'product';
  bool _trackStock = false;
  bool _isActive = true;
  bool _isLoading = true;
  bool _isSaving = false;
  String? _errorMessage;

  bool get _isEditing => widget.product != null;

  @override
  void initState() {
    super.initState();
    _service = CatalogService(widget.authService);
    final product = widget.product;
    _nameController = TextEditingController(text: product?.name);
    _skuController = TextEditingController(text: product?.sku);
    _barcodeController = TextEditingController(text: product?.barcode);
    _costPriceController = TextEditingController(
      text: product?.costPrice ?? '0',
    );
    _sellingPriceController = TextEditingController(
      text: product?.sellingPrice ?? '0',
    );
    _minimumStockController = TextEditingController(
      text: product?.minimumStock,
    );
    _descriptionController = TextEditingController(text: product?.description);
    _categoryId = product?.category?.id;
    _unitId = product?.unit?.id;
    _type = product?.type ?? 'product';
    _trackStock = product?.trackStock ?? false;
    _isActive = product?.isActive ?? true;
    _loadMasterData();
  }

  @override
  void dispose() {
    _nameController.dispose();
    _skuController.dispose();
    _barcodeController.dispose();
    _costPriceController.dispose();
    _sellingPriceController.dispose();
    _minimumStockController.dispose();
    _descriptionController.dispose();
    super.dispose();
  }

  Future<void> _loadMasterData() async {
    try {
      if (widget.authService.hasPermission('categories.view')) {
        _categories = await _service.getCategories();
      } else if (widget.product?.category != null) {
        _categories = [widget.product!.category!];
      }

      if (widget.authService.hasPermission('units.view')) {
        _units = await _service.getUnits();
      } else if (widget.product?.unit != null) {
        _units = [widget.product!.unit!];
      }

      if (mounted) setState(() {});
    } catch (error) {
      if (mounted) setState(() => _errorMessage = error.toString());
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  Future<void> _save() async {
    if (!_formKey.currentState!.validate()) return;

    setState(() {
      _isSaving = true;
      _errorMessage = null;
    });

    final data = <String, dynamic>{
      'name': _nameController.text.trim(),
      'type': _type,
      'category_id': _categoryId,
      'unit_id': _unitId,
      'sku': _nullable(_skuController.text),
      'barcode': _nullable(_barcodeController.text),
      'cost_price': _number(_costPriceController.text),
      'selling_price': _number(_sellingPriceController.text),
      'track_stock': _type == 'product' && _trackStock,
      'minimum_stock': _type == 'product' && _trackStock
          ? _nullableNumber(_minimumStockController.text)
          : null,
      'description': _nullable(_descriptionController.text),
      'is_active': _isActive,
    };

    try {
      if (_isEditing) {
        await _service.updateProduct(widget.product!.id, data);
      } else {
        await _service.createProduct(data);
      }
      if (mounted) Navigator.pop(context, true);
    } catch (error) {
      if (mounted) setState(() => _errorMessage = error.toString());
    } finally {
      if (mounted) setState(() => _isSaving = false);
    }
  }

  String? _nullable(String value) {
    final trimmed = value.trim();
    return trimmed.isEmpty ? null : trimmed;
  }

  String _number(String value) => value.trim().replaceAll(',', '.');

  String? _nullableNumber(String value) {
    final normalized = _number(value);
    return normalized.isEmpty ? null : normalized;
  }

  String? _validateNumber(String? value) {
    final normalized = _number(value ?? '');
    final number = double.tryParse(normalized);
    if (number == null) return 'Angka tidak valid';
    if (number < 0) return 'Nilai tidak boleh negatif';
    return null;
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(_isEditing ? 'Edit Produk' : 'Tambah Produk')),
      body: _isLoading
          ? const Center(child: CircularProgressIndicator())
          : Form(
              key: _formKey,
              child: ListView(
                padding: const EdgeInsets.all(24),
                children: [
                  TextFormField(
                    controller: _nameController,
                    decoration: const InputDecoration(labelText: 'Nama'),
                    validator: (value) => value == null || value.trim().isEmpty
                        ? 'Nama wajib diisi'
                        : null,
                  ),
                  const SizedBox(height: 12),
                  DropdownButtonFormField<String>(
                    initialValue: _type,
                    decoration: const InputDecoration(labelText: 'Tipe'),
                    items: const [
                      DropdownMenuItem(value: 'product', child: Text('Barang')),
                      DropdownMenuItem(value: 'service', child: Text('Jasa')),
                    ],
                    onChanged: _isSaving
                        ? null
                        : (value) {
                            setState(() {
                              _type = value!;
                              if (_type == 'service') _trackStock = false;
                            });
                          },
                  ),
                  const SizedBox(height: 12),
                  DropdownButtonFormField<int?>(
                    initialValue: _categoryId,
                    decoration: const InputDecoration(labelText: 'Kategori'),
                    items: [
                      const DropdownMenuItem<int?>(
                        value: null,
                        child: Text('Tanpa kategori'),
                      ),
                      ..._categories.map(
                        (item) => DropdownMenuItem<int?>(
                          value: item.id,
                          child: Text(item.name),
                        ),
                      ),
                    ],
                    onChanged: _isSaving
                        ? null
                        : (value) => setState(() => _categoryId = value),
                  ),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: _skuController,
                    decoration: const InputDecoration(labelText: 'SKU'),
                  ),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: _barcodeController,
                    decoration: const InputDecoration(labelText: 'Barcode'),
                  ),
                  const SizedBox(height: 12),
                  DropdownButtonFormField<int?>(
                    initialValue: _unitId,
                    decoration: const InputDecoration(labelText: 'Satuan'),
                    items: [
                      const DropdownMenuItem<int?>(
                        value: null,
                        child: Text('Tanpa satuan'),
                      ),
                      ..._units.map(
                        (item) => DropdownMenuItem<int?>(
                          value: item.id,
                          child: Text(
                            item.abbreviation == null
                                ? item.name
                                : '${item.name} (${item.abbreviation})',
                          ),
                        ),
                      ),
                    ],
                    onChanged: _isSaving
                        ? null
                        : (value) => setState(() => _unitId = value),
                  ),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: _costPriceController,
                    keyboardType: const TextInputType.numberWithOptions(
                      decimal: true,
                    ),
                    inputFormatters: [_decimalFormatter],
                    decoration: const InputDecoration(labelText: 'Harga Modal'),
                    validator: _validateNumber,
                  ),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: _sellingPriceController,
                    keyboardType: const TextInputType.numberWithOptions(
                      decimal: true,
                    ),
                    inputFormatters: [_decimalFormatter],
                    decoration: const InputDecoration(labelText: 'Harga Jual'),
                    validator: _validateNumber,
                  ),
                  if (_type == 'product') ...[
                    const SizedBox(height: 12),
                    SwitchListTile(
                      contentPadding: EdgeInsets.zero,
                      title: const Text('Lacak stok pada Tahap Inventory'),
                      value: _trackStock,
                      onChanged: _isSaving
                          ? null
                          : (value) => setState(() => _trackStock = value),
                    ),
                    if (_trackStock) ...[
                      const SizedBox(height: 12),
                      TextFormField(
                        controller: _minimumStockController,
                        keyboardType: const TextInputType.numberWithOptions(
                          decimal: true,
                        ),
                        inputFormatters: [_decimalFormatter],
                        decoration: const InputDecoration(
                          labelText: 'Stok Minimum',
                        ),
                        validator: (value) =>
                            value == null || value.trim().isEmpty
                            ? null
                            : _validateNumber(value),
                      ),
                    ],
                  ],
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: _descriptionController,
                    decoration: const InputDecoration(labelText: 'Deskripsi'),
                    maxLines: 3,
                  ),
                  const SizedBox(height: 12),
                  SwitchListTile(
                    contentPadding: EdgeInsets.zero,
                    title: const Text('Produk aktif'),
                    value: _isActive,
                    onChanged: _isSaving
                        ? null
                        : (value) => setState(() => _isActive = value),
                  ),
                  if (_errorMessage != null) ...[
                    const SizedBox(height: 12),
                    Text(
                      _errorMessage!,
                      style: TextStyle(
                        color: Theme.of(context).colorScheme.error,
                      ),
                    ),
                  ],
                  const SizedBox(height: 20),
                  FilledButton(
                    onPressed: _isSaving ? null : _save,
                    child: _isSaving
                        ? const SizedBox.square(
                            dimension: 20,
                            child: CircularProgressIndicator(strokeWidth: 2),
                          )
                        : const Text('Simpan'),
                  ),
                ],
              ),
            ),
    );
  }

  static final _decimalFormatter = FilteringTextInputFormatter.allow(
    RegExp(r'[0-9.,]'),
  );
}
