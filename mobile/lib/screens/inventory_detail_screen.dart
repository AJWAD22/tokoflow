import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../models/inventory_item.dart';
import '../models/stock_movement.dart';
import '../services/auth_service.dart';
import '../services/inventory_service.dart';

class InventoryDetailScreen extends StatefulWidget {
  const InventoryDetailScreen({
    super.key,
    required this.authService,
    required this.initialItem,
  });

  final AuthService authService;
  final InventoryItem initialItem;

  @override
  State<InventoryDetailScreen> createState() => _InventoryDetailScreenState();
}

class _InventoryDetailScreenState extends State<InventoryDetailScreen> {
  late final InventoryService _service;
  late InventoryItem _item;
  List<StockMovement> _movements = const [];
  bool _isLoading = true;
  String? _errorMessage;

  @override
  void initState() {
    super.initState();
    _service = InventoryService(widget.authService);
    _item = widget.initialItem;
    _refresh();
  }

  Future<void> _refresh() async {
    setState(() {
      _isLoading = true;
      _errorMessage = null;
    });

    try {
      final results = await Future.wait([
        _service.getDetail(_item.productId),
        _service.getMovements(_item.productId),
      ]);
      if (mounted) {
        setState(() {
          _item = results[0] as InventoryItem;
          _movements = results[1] as List<StockMovement>;
        });
      }
    } catch (error) {
      if (mounted) setState(() => _errorMessage = error.toString());
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  Future<void> _showAction(_StockAction action) async {
    final quantityController = TextEditingController();
    final noteController = TextEditingController();
    String? dialogError;
    var isSaving = false;
    String? difference;

    final changed = await showDialog<bool>(
      context: context,
      barrierDismissible: false,
      builder: (dialogContext) => StatefulBuilder(
        builder: (context, setDialogState) => AlertDialog(
          title: Text(action.label),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (action.isFinalQuantity)
                  Text('Stok sistem: ${_item.quantity} ${_item.unitLabel}'),
                const SizedBox(height: 12),
                TextField(
                  controller: quantityController,
                  autofocus: true,
                  keyboardType: const TextInputType.numberWithOptions(
                    decimal: true,
                  ),
                  inputFormatters: [_decimalFormatter],
                  decoration: InputDecoration(labelText: action.quantityLabel),
                  onChanged: action == _StockAction.opname
                      ? (value) {
                          final actual = double.tryParse(
                            value.replaceAll(',', '.'),
                          );
                          final system = double.tryParse(_item.quantity);
                          setDialogState(() {
                            difference = actual == null || system == null
                                ? null
                                : (actual - system).toStringAsFixed(3);
                          });
                        }
                      : null,
                ),
                if (difference != null) ...[
                  const SizedBox(height: 8),
                  Text('Selisih: $difference ${_item.unitLabel}'),
                ],
                const SizedBox(height: 12),
                TextField(
                  controller: noteController,
                  decoration: const InputDecoration(labelText: 'Catatan'),
                  maxLines: 2,
                ),
                if (dialogError != null) ...[
                  const SizedBox(height: 12),
                  Text(
                    dialogError!,
                    style: TextStyle(
                      color: Theme.of(context).colorScheme.error,
                    ),
                  ),
                ],
              ],
            ),
          ),
          actions: [
            TextButton(
              onPressed: isSaving
                  ? null
                  : () => Navigator.pop(dialogContext, false),
              child: const Text('Batal'),
            ),
            FilledButton(
              onPressed: isSaving
                  ? null
                  : () async {
                      final normalized = quantityController.text
                          .trim()
                          .replaceAll(',', '.');
                      final quantity = double.tryParse(normalized);
                      final valid =
                          quantity != null &&
                          (action.isFinalQuantity
                              ? quantity >= 0
                              : quantity > 0);
                      if (!valid) {
                        setDialogState(() {
                          dialogError = action.isFinalQuantity
                              ? 'Jumlah harus 0 atau lebih'
                              : 'Jumlah harus lebih dari 0';
                        });
                        return;
                      }

                      setDialogState(() {
                        isSaving = true;
                        dialogError = null;
                      });
                      try {
                        await _performAction(
                          action,
                          normalized,
                          _nullable(noteController.text),
                        );
                        if (dialogContext.mounted) {
                          Navigator.pop(dialogContext, true);
                        }
                      } catch (error) {
                        if (dialogContext.mounted) {
                          setDialogState(() {
                            isSaving = false;
                            dialogError = error.toString();
                          });
                        }
                      }
                    },
              child: isSaving
                  ? const SizedBox.square(
                      dimension: 18,
                      child: CircularProgressIndicator(strokeWidth: 2),
                    )
                  : const Text('Simpan'),
            ),
          ],
        ),
      ),
    );

    quantityController.dispose();
    noteController.dispose();
    if (changed == true) {
      await _refresh();
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('${action.label} berhasil disimpan')),
        );
      }
    }
  }

  Future<void> _performAction(
    _StockAction action,
    String quantity,
    String? note,
  ) {
    return switch (action) {
      _StockAction.stockIn => _service.stockIn(_item.productId, quantity, note),
      _StockAction.stockOut => _service.stockOut(
        _item.productId,
        quantity,
        note,
      ),
      _StockAction.damaged => _service.damaged(_item.productId, quantity, note),
      _StockAction.lost => _service.lost(_item.productId, quantity, note),
      _StockAction.adjust => _service.adjust(_item.productId, quantity, note),
      _StockAction.opname => _service.opname(_item.productId, quantity, note),
    };
  }

  String? _nullable(String value) {
    final trimmed = value.trim();
    return trimmed.isEmpty ? null : trimmed;
  }

  @override
  Widget build(BuildContext context) {
    final unit = _item.unitLabel.isEmpty ? '' : ' ${_item.unitLabel}';

    return Scaffold(
      appBar: AppBar(title: Text(_item.productName)),
      body: RefreshIndicator(
        onRefresh: _refresh,
        child: _isLoading
            ? const Center(child: CircularProgressIndicator())
            : _errorMessage != null
            ? ListView(
                children: [
                  const SizedBox(height: 100),
                  Text(_errorMessage!, textAlign: TextAlign.center),
                  TextButton(
                    onPressed: _refresh,
                    child: const Text('Coba lagi'),
                  ),
                ],
              )
            : ListView(
                padding: const EdgeInsets.all(24),
                children: [
                  Text(
                    'Stok Sekarang',
                    style: Theme.of(context).textTheme.titleMedium,
                  ),
                  Text(
                    '${_item.quantity}$unit',
                    style: Theme.of(context).textTheme.displaySmall,
                  ),
                  const SizedBox(height: 8),
                  Text(
                    _item.minimumStock == null
                        ? 'Stok minimum tidak diatur'
                        : 'Stok minimum ${_item.minimumStock}$unit',
                  ),
                  const SizedBox(height: 4),
                  Text(
                    _item.lowStock ? 'Stok Menipis' : 'Aman',
                    style: TextStyle(
                      color: _item.lowStock
                          ? Theme.of(context).colorScheme.error
                          : Colors.green,
                      fontWeight: FontWeight.bold,
                    ),
                  ),
                  const SizedBox(height: 24),
                  _buildActions(),
                  const SizedBox(height: 32),
                  Text(
                    'Riwayat Stok',
                    style: Theme.of(context).textTheme.titleLarge,
                  ),
                  const SizedBox(height: 8),
                  if (_movements.isEmpty)
                    const Text('Belum ada pergerakan stok.')
                  else
                    ..._movements.map(_movementTile),
                ],
              ),
      ),
    );
  }

  Widget _buildActions() {
    final actions = <_StockAction>[
      if (widget.authService.hasPermission('inventory.stock_in'))
        _StockAction.stockIn,
      if (widget.authService.hasPermission('inventory.stock_out')) ...[
        _StockAction.stockOut,
        _StockAction.damaged,
        _StockAction.lost,
      ],
      if (widget.authService.hasPermission('inventory.adjust'))
        _StockAction.adjust,
      if (widget.authService.hasPermission('inventory.opname'))
        _StockAction.opname,
    ];

    if (actions.isEmpty) return const SizedBox.shrink();

    return Wrap(
      spacing: 8,
      runSpacing: 8,
      children: actions
          .map(
            (action) => OutlinedButton(
              onPressed: () => _showAction(action),
              child: Text(action.label),
            ),
          )
          .toList(),
    );
  }

  Widget _movementTile(StockMovement movement) {
    final isPositive = !movement.quantity.startsWith('-');
    final sign = isPositive ? '+' : '';

    return Card(
      margin: const EdgeInsets.only(top: 8),
      child: ListTile(
        leading: Text(
          '$sign${movement.quantity}',
          style: TextStyle(
            color: isPositive
                ? Colors.green
                : Theme.of(context).colorScheme.error,
            fontWeight: FontWeight.bold,
          ),
        ),
        title: Text(movement.typeLabel),
        subtitle: Text(
          '${movement.note ?? 'Tanpa catatan'}\n'
          '${movement.userName} • ${_formatDate(movement.createdAt)}\n'
          '${movement.quantityBefore} → ${movement.quantityAfter}',
        ),
        isThreeLine: true,
      ),
    );
  }

  String _formatDate(DateTime date) {
    String two(int value) => value.toString().padLeft(2, '0');
    return '${two(date.day)}/${two(date.month)}/${date.year} '
        '${two(date.hour)}:${two(date.minute)}';
  }

  static final _decimalFormatter = FilteringTextInputFormatter.allow(
    RegExp(r'[0-9.,]'),
  );
}

enum _StockAction { stockIn, stockOut, damaged, lost, adjust, opname }

extension on _StockAction {
  String get label => switch (this) {
    _StockAction.stockIn => 'Stok Masuk',
    _StockAction.stockOut => 'Stok Keluar',
    _StockAction.damaged => 'Rusak',
    _StockAction.lost => 'Hilang',
    _StockAction.adjust => 'Penyesuaian',
    _StockAction.opname => 'Stock Opname',
  };

  String get quantityLabel => switch (this) {
    _StockAction.adjust => 'Stok akhir',
    _StockAction.opname => 'Stok fisik',
    _ => 'Jumlah',
  };

  bool get isFinalQuantity =>
      this == _StockAction.adjust || this == _StockAction.opname;
}
