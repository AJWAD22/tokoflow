import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../core/formatters.dart';
import '../models/cashier_product.dart';
import '../models/sale.dart';
import '../services/auth_service.dart';
import '../services/sale_service.dart';
import 'receipt_screen.dart';

class CashierScreen extends StatefulWidget {
  const CashierScreen({super.key, required this.authService, this.initialSale});

  final AuthService authService;
  final Sale? initialSale;

  @override
  State<CashierScreen> createState() => _CashierScreenState();
}

class _CashierScreenState extends State<CashierScreen> {
  late final SaleService _service;
  final _searchController = TextEditingController();
  Sale? _sale;
  List<CashierProduct> _products = const [];
  bool _loading = true;
  bool _searching = false;
  bool _saving = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _service = SaleService(widget.authService);
    _initialize();
  }

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  Future<void> _initialize() async {
    try {
      final initial = widget.initialSale;
      final sale = initial == null
          ? await _service.createSale()
          : initial.status == 'held'
          ? await _service.resume(initial.id)
          : await _service.getSale(initial.id);
      final products = await _service.searchProducts('');
      if (mounted) {
        setState(() {
          _sale = sale;
          _products = products;
        });
      }
    } catch (error) {
      if (mounted) setState(() => _error = error.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _search() async {
    setState(() => _searching = true);
    try {
      final products = await _service.searchProducts(_searchController.text);
      if (mounted) setState(() => _products = products);
    } catch (error) {
      _showError(error);
    } finally {
      if (mounted) setState(() => _searching = false);
    }
  }

  Future<void> _addProduct(CashierProduct product) async {
    final sale = _sale;
    if (sale == null || _saving) return;
    await _runMutation(_service.addProduct(sale.id, product.id));
  }

  Future<void> _showManualItem() async {
    final name = TextEditingController();
    final quantity = TextEditingController(text: '1');
    final price = TextEditingController();
    final note = TextEditingController();
    String? error;
    final input = await showDialog<_ManualInput>(
      context: context,
      builder: (dialogContext) => StatefulBuilder(
        builder: (context, setDialogState) => AlertDialog(
          title: const Text('Item Manual'),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                TextField(
                  controller: name,
                  autofocus: true,
                  decoration: const InputDecoration(labelText: 'Nama'),
                ),
                TextField(
                  controller: quantity,
                  keyboardType: const TextInputType.numberWithOptions(
                    decimal: true,
                  ),
                  inputFormatters: [_decimalFormatter],
                  decoration: const InputDecoration(labelText: 'Jumlah'),
                ),
                TextField(
                  controller: price,
                  keyboardType: const TextInputType.numberWithOptions(
                    decimal: true,
                  ),
                  inputFormatters: [_decimalFormatter],
                  decoration: const InputDecoration(labelText: 'Harga'),
                ),
                TextField(
                  controller: note,
                  decoration: const InputDecoration(
                    labelText: 'Catatan (opsional)',
                  ),
                ),
                if (error != null)
                  Text(
                    error!,
                    style: TextStyle(
                      color: Theme.of(context).colorScheme.error,
                    ),
                  ),
              ],
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialogContext),
              child: const Text('Batal'),
            ),
            FilledButton(
              onPressed: () {
                final parsedQuantity = _number(quantity.text);
                final parsedPrice = _number(price.text);
                if (name.text.trim().isEmpty ||
                    parsedQuantity == null ||
                    parsedQuantity <= 0 ||
                    parsedPrice == null ||
                    parsedPrice < 0) {
                  setDialogState(
                    () => error = 'Isi nama, jumlah, dan harga dengan benar.',
                  );
                  return;
                }
                Navigator.pop(
                  dialogContext,
                  _ManualInput(
                    name.text.trim(),
                    _normalized(quantity.text),
                    _normalized(price.text),
                    _nullable(note.text),
                  ),
                );
              },
              child: const Text('Tambah'),
            ),
          ],
        ),
      ),
    );
    name.dispose();
    quantity.dispose();
    price.dispose();
    note.dispose();

    final sale = _sale;
    if (input != null && sale != null) {
      await _runMutation(
        _service.addManualItem(
          sale.id,
          name: input.name,
          quantity: input.quantity,
          unitPrice: input.price,
          note: input.note,
        ),
      );
    }
  }

  Future<void> _editItem(SaleItem item) async {
    final quantity = TextEditingController(text: formatQuantity(item.quantity));
    final price = TextEditingController(text: item.unitPrice);
    final note = TextEditingController(text: item.note ?? '');
    final discount = TextEditingController(text: item.discountAmount);
    String? error;
    var discountType = 'amount';
    final canChangePrice = widget.authService.hasPermission(
      'sales.change_price',
    );
    final canDiscount = widget.authService.hasPermission('sales.discount');
    final action = await showDialog<_ItemAction>(
      context: context,
      builder: (dialogContext) => StatefulBuilder(
        builder: (context, setDialogState) => AlertDialog(
          title: Text(item.name),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                TextField(
                  controller: quantity,
                  keyboardType: const TextInputType.numberWithOptions(
                    decimal: true,
                  ),
                  inputFormatters: [_decimalFormatter],
                  decoration: const InputDecoration(labelText: 'Jumlah'),
                ),
                TextField(
                  controller: price,
                  enabled: canChangePrice,
                  keyboardType: const TextInputType.numberWithOptions(
                    decimal: true,
                  ),
                  inputFormatters: [_decimalFormatter],
                  decoration: InputDecoration(
                    labelText: 'Harga',
                    helperText: canChangePrice
                        ? null
                        : 'Tidak memiliki izin ubah harga',
                  ),
                ),
                TextField(
                  controller: note,
                  decoration: const InputDecoration(labelText: 'Catatan'),
                ),
                if (canDiscount) ...[
                  DropdownButtonFormField<String>(
                    initialValue: discountType,
                    decoration: const InputDecoration(
                      labelText: 'Jenis diskon',
                    ),
                    items: const [
                      DropdownMenuItem(value: 'amount', child: Text('Nominal')),
                      DropdownMenuItem(value: 'percent', child: Text('Persen')),
                    ],
                    onChanged: (value) =>
                        setDialogState(() => discountType = value ?? 'amount'),
                  ),
                  TextField(
                    controller: discount,
                    keyboardType: const TextInputType.numberWithOptions(
                      decimal: true,
                    ),
                    inputFormatters: [_decimalFormatter],
                    decoration: const InputDecoration(
                      labelText: 'Nilai diskon',
                    ),
                  ),
                ],
                if (error != null)
                  Text(
                    error!,
                    style: TextStyle(
                      color: Theme.of(context).colorScheme.error,
                    ),
                  ),
              ],
            ),
          ),
          actions: [
            TextButton(
              onPressed: () =>
                  Navigator.pop(dialogContext, const _ItemAction.delete()),
              child: const Text('Hapus'),
            ),
            TextButton(
              onPressed: () => Navigator.pop(dialogContext),
              child: const Text('Batal'),
            ),
            FilledButton(
              onPressed: () {
                final parsedQuantity = _number(quantity.text);
                final parsedPrice = _number(price.text);
                if (parsedQuantity == null ||
                    parsedQuantity <= 0 ||
                    parsedPrice == null ||
                    parsedPrice < 0) {
                  setDialogState(
                    () => error = 'Jumlah atau harga tidak valid.',
                  );
                  return;
                }
                Navigator.pop(
                  dialogContext,
                  _ItemAction.update(
                    _normalized(quantity.text),
                    canChangePrice ? _normalized(price.text) : null,
                    _nullable(note.text),
                    canDiscount ? discountType : null,
                    canDiscount ? _normalized(discount.text) : null,
                  ),
                );
              },
              child: const Text('Simpan'),
            ),
          ],
        ),
      ),
    );
    quantity.dispose();
    price.dispose();
    note.dispose();
    discount.dispose();

    final sale = _sale;
    if (action == null || sale == null) return;
    if (action.delete) {
      await _runMutation(_service.deleteItem(sale.id, item.id));
    } else {
      await _runMutation(
        _service.updateItem(
          sale.id,
          item.id,
          quantity: action.quantity!,
          unitPrice: action.price,
          note: action.note,
          discountType: action.discountType,
          discountValue: action.discountValue,
        ),
      );
    }
  }

  Future<void> _changeQuantity(SaleItem item, double delta) async {
    final value = (double.tryParse(item.quantity) ?? 0) + delta;
    if (value <= 0) return;
    final sale = _sale;
    if (sale == null) return;
    await _runMutation(
      _service.updateItem(
        sale.id,
        item.id,
        quantity: value.toStringAsFixed(3),
        note: item.note,
      ),
    );
  }

  Future<void> _hold() async {
    final sale = _sale;
    if (sale == null || sale.items.isEmpty) return;
    try {
      await _service.hold(sale.id);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Transaksi berhasil ditahan')),
        );
        Navigator.pop(context, true);
      }
    } catch (error) {
      _showError(error);
    }
  }

  Future<void> _showSaleDiscount() async {
    final value = TextEditingController(text: '0');
    var type = 'amount';
    final input = await showDialog<List<String>>(
      context: context,
      builder: (context) => StatefulBuilder(
        builder: (context, setState) => AlertDialog(
          title: const Text('Diskon Transaksi'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              DropdownButtonFormField<String>(
                initialValue: type,
                items: const [
                  DropdownMenuItem(value: 'amount', child: Text('Nominal')),
                  DropdownMenuItem(value: 'percent', child: Text('Persen')),
                ],
                onChanged: (item) => setState(() => type = item ?? 'amount'),
              ),
              TextField(
                controller: value,
                keyboardType: const TextInputType.numberWithOptions(
                  decimal: true,
                ),
                inputFormatters: [_decimalFormatter],
                decoration: const InputDecoration(labelText: 'Nilai'),
              ),
            ],
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(context),
              child: const Text('Batal'),
            ),
            FilledButton(
              onPressed: () =>
                  Navigator.pop(context, [type, _normalized(value.text)]),
              child: const Text('Terapkan'),
            ),
          ],
        ),
      ),
    );
    value.dispose();
    if (input != null && _sale != null) {
      await _runMutation(_service.discountSale(_sale!.id, input[0], input[1]));
    }
  }

  Future<void> _showBonus() async {
    if (_products.isEmpty) return;
    var productId = _products.first.id;
    final quantity = TextEditingController(text: '1');
    final input = await showDialog<List<String>>(
      context: context,
      builder: (context) => StatefulBuilder(
        builder: (context, setState) => AlertDialog(
          title: const Text('Tambah Bonus'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              DropdownButtonFormField<int>(
                initialValue: productId,
                isExpanded: true,
                items: _products
                    .map(
                      (item) => DropdownMenuItem(
                        value: item.id,
                        child: Text(item.name),
                      ),
                    )
                    .toList(),
                onChanged: (value) =>
                    setState(() => productId = value ?? productId),
              ),
              TextField(
                controller: quantity,
                keyboardType: const TextInputType.numberWithOptions(
                  decimal: true,
                ),
                inputFormatters: [_decimalFormatter],
                decoration: const InputDecoration(labelText: 'Jumlah'),
              ),
            ],
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(context),
              child: const Text('Batal'),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(context, [
                productId.toString(),
                _normalized(quantity.text),
              ]),
              child: const Text('Tambah'),
            ),
          ],
        ),
      ),
    );
    quantity.dispose();
    if (input != null && _sale != null) {
      await _runMutation(
        _service.addBonus(_sale!.id, int.parse(input[0]), input[1]),
      );
    }
  }

  Future<void> _cancel() async {
    final sale = _sale;
    if (sale == null) return;
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Batalkan transaksi?'),
        content: const Text(
          'Transaksi draft akan dibatalkan tanpa mengubah stok.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Tidak'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Batalkan'),
          ),
        ],
      ),
    );
    if (confirmed != true) return;
    try {
      await _service.cancel(sale.id);
      if (mounted) Navigator.pop(context, true);
    } catch (error) {
      _showError(error);
    }
  }

  Future<void> _checkout() async {
    final sale = _sale;
    if (sale == null || sale.items.isEmpty) return;
    var method = 'cash';
    final amount = TextEditingController(text: sale.grandTotal);
    final reference = TextEditingController();
    String? error;
    final input = await showDialog<_PaymentInput>(
      context: context,
      builder: (dialogContext) => StatefulBuilder(
        builder: (context, setDialogState) {
          final paid = _number(amount.text) ?? 0;
          final total = _number(sale.grandTotal) ?? 0;
          final change = paid - total;
          return AlertDialog(
            title: const Text('Pembayaran'),
            content: SingleChildScrollView(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text('Total: ${formatRupiah(sale.grandTotal)}'),
                  DropdownButtonFormField<String>(
                    initialValue: method,
                    decoration: const InputDecoration(labelText: 'Metode'),
                    items: const [
                      DropdownMenuItem(value: 'cash', child: Text('Tunai')),
                      DropdownMenuItem(value: 'qris', child: Text('QRIS')),
                      DropdownMenuItem(
                        value: 'transfer',
                        child: Text('Transfer'),
                      ),
                    ],
                    onChanged: (value) =>
                        setDialogState(() => method = value ?? 'cash'),
                  ),
                  TextField(
                    controller: amount,
                    keyboardType: const TextInputType.numberWithOptions(
                      decimal: true,
                    ),
                    inputFormatters: [_decimalFormatter],
                    decoration: const InputDecoration(
                      labelText: 'Jumlah dibayar',
                    ),
                    onChanged: (_) => setDialogState(() {}),
                  ),
                  if (method != 'cash')
                    TextField(
                      controller: reference,
                      decoration: const InputDecoration(
                        labelText: 'Referensi (opsional)',
                      ),
                    ),
                  if (method == 'cash')
                    Padding(
                      padding: const EdgeInsets.only(top: 8),
                      child: Text(
                        'Kembalian: ${formatRupiah((change < 0 ? 0 : change).toString())}',
                      ),
                    ),
                  if (error != null)
                    Text(
                      error!,
                      style: TextStyle(
                        color: Theme.of(context).colorScheme.error,
                      ),
                    ),
                ],
              ),
            ),
            actions: [
              TextButton(
                onPressed: () => Navigator.pop(dialogContext),
                child: const Text('Batal'),
              ),
              FilledButton(
                onPressed: () {
                  final value = _number(amount.text);
                  if (value == null || value < total) {
                    setDialogState(
                      () => error = 'Pembayaran harus mencukupi total.',
                    );
                    return;
                  }
                  Navigator.pop(
                    dialogContext,
                    _PaymentInput(
                      method,
                      _normalized(amount.text),
                      _nullable(reference.text),
                    ),
                  );
                },
                child: const Text('Bayar'),
              ),
            ],
          );
        },
      ),
    );
    amount.dispose();
    reference.dispose();
    if (input == null) return;

    setState(() => _saving = true);
    try {
      final completed = await _service.checkout(
        sale.id,
        method: input.method,
        amount: input.amount,
        reference: input.reference,
      );
      if (!mounted) return;
      setState(() => _sale = completed);
      final next = await _showSuccess(completed);
      if (!mounted) return;
      if (next == 'receipt') {
        await Navigator.of(context).push(
          MaterialPageRoute(builder: (_) => ReceiptScreen(sale: completed)),
        );
        if (mounted) Navigator.pop(context, true);
      } else if (next == 'new') {
        setState(() => _loading = true);
        final fresh = await _service.createSale();
        if (mounted) setState(() => _sale = fresh);
      } else {
        Navigator.pop(context, true);
      }
    } catch (error) {
      _showError(error);
    } finally {
      if (mounted) {
        setState(() {
          _saving = false;
          _loading = false;
        });
      }
    }
  }

  Future<String?> _showSuccess(Sale sale) {
    return showDialog<String>(
      context: context,
      barrierDismissible: false,
      builder: (context) => AlertDialog(
        title: const Text('Transaksi Berhasil'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(sale.invoiceNumber),
            const SizedBox(height: 12),
            Text('Total ${formatRupiah(sale.grandTotal)}'),
            Text('Bayar ${formatRupiah(sale.paidAmount)}'),
            Text('Kembalian ${formatRupiah(sale.changeAmount)}'),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, 'receipt'),
            child: const Text('Lihat Struk'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, 'new'),
            child: const Text('Transaksi Baru'),
          ),
          TextButton(
            onPressed: () => Navigator.pop(context, 'close'),
            child: const Text('Tutup'),
          ),
        ],
      ),
    );
  }

  Future<void> _runMutation(Future<Sale> operation) async {
    setState(() => _saving = true);
    try {
      final sale = await operation;
      if (mounted) setState(() => _sale = sale);
    } catch (error) {
      _showError(error);
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  void _showError(Object error) {
    if (!mounted) return;
    ScaffoldMessenger.of(context)
        .showSnackBar(SnackBar(content: Text(error.toString())));
  }

  @override
  Widget build(BuildContext context) {
    final sale = _sale;
    return Scaffold(
      appBar: AppBar(
        title: Text(sale?.invoiceNumber ?? 'Kasir'),
        actions: [
          if (sale != null && widget.authService.hasPermission('sales.cancel'))
            IconButton(
              onPressed: _saving ? null : _cancel,
              icon: const Icon(Icons.cancel_outlined),
            ),
        ],
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
          ? Center(child: Text(_error!))
          : sale == null
          ? const Center(child: Text('Transaksi tidak tersedia'))
          : ListView(
              padding: const EdgeInsets.all(16),
              children: [
                Text(
                  'Cabang: ${widget.authService.selectedBranch?.name ?? 'Cabang Utama'}',
                  style: Theme.of(context).textTheme.titleMedium,
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: _searchController,
                  decoration: InputDecoration(
                    labelText: 'Cari nama / SKU / barcode',
                    suffixIcon: _searching
                        ? const Padding(
                            padding: EdgeInsets.all(12),
                            child: CircularProgressIndicator(strokeWidth: 2),
                          )
                        : IconButton(
                            onPressed: _search,
                            icon: const Icon(Icons.search),
                          ),
                  ),
                  onSubmitted: (_) => _search(),
                ),
                const SizedBox(height: 8),
                SizedBox(
                  height: 150,
                  child: _products.isEmpty
                      ? const Center(child: Text('Produk tidak ditemukan'))
                      : ListView.builder(
                          scrollDirection: Axis.horizontal,
                          itemCount: _products.length,
                          itemBuilder: (context, index) {
                            final product = _products[index];
                            return SizedBox(
                              width: 190,
                              child: Card(
                                child: InkWell(
                                  onTap: _saving
                                      ? null
                                      : () => _addProduct(product),
                                  child: Padding(
                                    padding: const EdgeInsets.all(12),
                                    child: Column(
                                      crossAxisAlignment:
                                          CrossAxisAlignment.start,
                                      children: [
                                        Text(
                                          product.name,
                                          maxLines: 2,
                                          overflow: TextOverflow.ellipsis,
                                        ),
                                        Text(
                                          product.sku ?? product.barcode ?? '-',
                                        ),
                                        const Spacer(),
                                        Text(
                                          formatRupiah(product.sellingPrice),
                                        ),
                                        if (product.trackStock)
                                          Text(
                                            'Stok ${formatQuantity(product.availableStock ?? '0')}',
                                          ),
                                      ],
                                    ),
                                  ),
                                ),
                              ),
                            );
                          },
                        ),
                ),
                const Divider(height: 32),
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Text(
                      'Keranjang',
                      style: Theme.of(context).textTheme.titleLarge,
                    ),
                    TextButton.icon(
                      onPressed: _saving ? null : _showManualItem,
                      icon: const Icon(Icons.add),
                      label: const Text('Item Manual'),
                    ),
                    if (widget.authService.hasPermission('sales.bonus'))
                      TextButton.icon(
                        onPressed: _saving ? null : _showBonus,
                        icon: const Icon(Icons.card_giftcard),
                        label: const Text('Bonus'),
                      ),
                  ],
                ),
                if (sale.items.isEmpty)
                  const Padding(
                    padding: EdgeInsets.all(24),
                    child: Text(
                      'Keranjang masih kosong.',
                      textAlign: TextAlign.center,
                    ),
                  )
                else
                  ...sale.items.map(
                    (item) => Card(
                      child: ListTile(
                        onTap: _saving ? null : () => _editItem(item),
                        title: Text(item.name),
                        subtitle: Text(
                          '${formatQuantity(item.quantity)} x ${formatRupiah(item.unitPrice)}'
                          '${item.itemType == 'bonus' ? '\nBONUS' : ''}'
                          '${double.tryParse(item.discountAmount) == 0 ? '' : '\nDiskon ${formatRupiah(item.discountAmount)}'}'
                          '${item.note == null ? '' : '\n${item.note}'}',
                        ),
                        trailing: SizedBox(
                          width: 150,
                          child: Row(
                            mainAxisAlignment: MainAxisAlignment.end,
                            children: [
                              IconButton(
                                onPressed: _saving
                                    ? null
                                    : () => _changeQuantity(item, -1),
                                icon: const Icon(Icons.remove_circle_outline),
                              ),
                              Text(formatQuantity(item.quantity)),
                              IconButton(
                                onPressed: _saving
                                    ? null
                                    : () => _changeQuantity(item, 1),
                                icon: const Icon(Icons.add_circle_outline),
                              ),
                            ],
                          ),
                        ),
                      ),
                    ),
                  ),
                const Divider(height: 32),
                if (widget.authService.hasPermission('sales.discount'))
                  Wrap(
                    spacing: 8,
                    children: [
                      OutlinedButton(
                        onPressed: _saving ? null : _showSaleDiscount,
                        child: const Text('Diskon Transaksi'),
                      ),
                      OutlinedButton(
                        onPressed: _saving
                            ? null
                            : () => _runMutation(
                                _service.applyPromotions(sale.id),
                              ),
                        child: const Text('Terapkan Promo'),
                      ),
                    ],
                  ),
                if (double.tryParse(sale.discountTotal) != 0)
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      const Text('Diskon'),
                      Text('-${formatRupiah(sale.discountTotal)}'),
                    ],
                  ),
                if (sale.promotionName != null)
                  Text('Promo: ${sale.promotionName}'),
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Text(
                      'Total',
                      style: Theme.of(context).textTheme.titleLarge,
                    ),
                    Text(
                      formatRupiah(sale.grandTotal),
                      style: Theme.of(context).textTheme.headlineSmall,
                    ),
                  ],
                ),
                const SizedBox(height: 16),
                Row(
                  children: [
                    if (widget.authService.hasPermission('sales.hold')) ...[
                      Expanded(
                        child: OutlinedButton(
                          onPressed: _saving || sale.items.isEmpty
                              ? null
                              : _hold,
                          child: const Text('Hold'),
                        ),
                      ),
                      const SizedBox(width: 12),
                    ],
                    Expanded(
                      child: FilledButton(
                        onPressed: _saving || sale.items.isEmpty
                            ? null
                            : _checkout,
                        child: _saving
                            ? const SizedBox.square(
                                dimension: 20,
                                child: CircularProgressIndicator(
                                  strokeWidth: 2,
                                ),
                              )
                            : const Text('Bayar'),
                      ),
                    ),
                  ],
                ),
              ],
            ),
    );
  }

  static double? _number(String value) => double.tryParse(_normalized(value));
  static String _normalized(String value) => value.trim().replaceAll(',', '.');
  static String? _nullable(String value) {
    final trimmed = value.trim();
    return trimmed.isEmpty ? null : trimmed;
  }

  static final _decimalFormatter = FilteringTextInputFormatter.allow(
    RegExp(r'[0-9.,]'),
  );
}

class _ManualInput {
  const _ManualInput(this.name, this.quantity, this.price, this.note);
  final String name;
  final String quantity;
  final String price;
  final String? note;
}

class _ItemAction {
  const _ItemAction.update(
    this.quantity,
    this.price,
    this.note,
    this.discountType,
    this.discountValue,
  ) : delete = false;
  const _ItemAction.delete()
    : delete = true,
      quantity = null,
      price = null,
      note = null,
      discountType = null,
      discountValue = null;
  final bool delete;
  final String? quantity;
  final String? price;
  final String? note;
  final String? discountType;
  final String? discountValue;
}

class _PaymentInput {
  const _PaymentInput(this.method, this.amount, this.reference);
  final String method;
  final String amount;
  final String? reference;
}
