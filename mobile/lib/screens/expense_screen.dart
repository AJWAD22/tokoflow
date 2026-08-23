import 'package:flutter/material.dart';

import '../core/formatters.dart';
import '../models/expense.dart';
import '../services/auth_service.dart';
import '../services/expense_service.dart';
import '../widgets/app_states.dart';

class ExpenseScreen extends StatefulWidget {
  const ExpenseScreen({super.key, required this.authService});
  final AuthService authService;
  @override
  State<ExpenseScreen> createState() => _ExpenseScreenState();
}

class _ExpenseScreenState extends State<ExpenseScreen> {
  late final ExpenseService _service;
  List<Expense> _expenses = const [];
  List<ExpenseCategory> _categories = const [];
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _service = ExpenseService(widget.authService);
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final values = await Future.wait([
        _service.getExpenses(),
        _service.getCategories(),
      ]);
      if (mounted) {
        setState(() {
          _expenses = values[0] as List<Expense>;
          _categories = values[1] as List<ExpenseCategory>;
        });
      }
    } catch (error) {
      if (mounted) setState(() => _error = error.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _delete(Expense item) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Hapus pengeluaran?'),
        content: Text(
          '${item.description}\n${formatRupiah(item.amount)}\n\nTindakan ini tidak dapat dibatalkan.',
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
            child: const Text('Hapus'),
          ),
        ],
      ),
    );
    if (confirmed != true) return;
    try {
      await _service.delete(item.id);
      await _load();
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(error.toString())));
      }
    }
  }

  Future<void> _form([Expense? existing]) async {
    final description = TextEditingController(
      text: existing?.description ?? '',
    );
    final amount = TextEditingController(text: existing?.amount ?? '');
    int? categoryId = existing?.category?.id;
    final data = await showDialog<Map<String, dynamic>>(
      context: context,
      builder: (context) => StatefulBuilder(
        builder: (context, setState) => AlertDialog(
          title: Text(
            existing == null ? 'Tambah Pengeluaran' : 'Edit Pengeluaran',
          ),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              DropdownButtonFormField<int?>(
                initialValue: categoryId,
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
                onChanged: (value) => setState(() => categoryId = value),
              ),
              TextField(
                controller: description,
                decoration: const InputDecoration(labelText: 'Deskripsi'),
              ),
              TextField(
                controller: amount,
                keyboardType: TextInputType.number,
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
              onPressed: () => Navigator.pop(context, {
                'expense_category_id': categoryId,
                'description': description.text.trim(),
                'amount': amount.text,
                'expense_date': DateTime.now().toIso8601String().substring(
                  0,
                  10,
                ),
              }),
              child: const Text('Simpan'),
            ),
          ],
        ),
      ),
    );
    description.dispose();
    amount.dispose();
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

  Future<void> _category() async {
    final controller = TextEditingController();
    final name = await showDialog<String>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Kategori Baru'),
        content: TextField(controller: controller),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context),
            child: const Text('Batal'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, controller.text.trim()),
            child: const Text('Simpan'),
          ),
        ],
      ),
    );
    controller.dispose();
    if (name?.isNotEmpty == true) {
      await _service.createCategory(name!);
      await _load();
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      title: const Text('Pengeluaran'),
      actions: [
        if (widget.authService.isOwner)
          IconButton(
            onPressed: _category,
            icon: const Icon(Icons.category_outlined),
          ),
      ],
    ),
    floatingActionButton: widget.authService.hasPermission('expenses.create')
        ? FloatingActionButton(
            onPressed: () => _form(),
            child: const Icon(Icons.add),
          )
        : null,
    body: _loading
        ? const AppLoadingState(label: 'Memuat pengeluaran...')
        : _error != null
        ? AppErrorState(message: _error!, onRetry: _load)
        : _expenses.isEmpty
        ? AppEmptyState(
            icon: Icons.account_balance_wallet_outlined,
            title: 'Belum ada pengeluaran',
            message:
                'Pengeluaran operasional yang dicatat akan tampil di sini.',
            actionLabel: widget.authService.hasPermission('expenses.create')
                ? 'Tambah pengeluaran'
                : null,
            onAction: widget.authService.hasPermission('expenses.create')
                ? () => _form()
                : null,
          )
        : RefreshIndicator(
            onRefresh: _load,
            child: ListView(
              padding: const EdgeInsets.all(16),
              children: _expenses
                  .map(
                    (item) => Card(
                      child: ListTile(
                        onTap: widget.authService.hasPermission('expenses.edit')
                            ? () => _form(item)
                            : null,
                        title: Text(item.description),
                        subtitle: Text(
                          '${item.category?.name ?? 'Tanpa kategori'} · ${item.expenseDate.toIso8601String().substring(0, 10)}',
                        ),
                        trailing: Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Text(formatRupiah(item.amount)),
                            if (widget.authService.hasPermission(
                              'expenses.delete',
                            ))
                              IconButton(
                                tooltip: 'Hapus pengeluaran',
                                onPressed: () => _delete(item),
                                icon: const Icon(Icons.delete_outline),
                              ),
                          ],
                        ),
                      ),
                    ),
                  )
                  .toList(),
            ),
          ),
  );
}
