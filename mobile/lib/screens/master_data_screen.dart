import 'package:flutter/material.dart';

import '../services/auth_service.dart';
import '../services/catalog_service.dart';

enum MasterDataKind { category, unit }

class MasterDataScreen extends StatefulWidget {
  const MasterDataScreen({
    super.key,
    required this.authService,
    required this.kind,
  });

  final AuthService authService;
  final MasterDataKind kind;

  @override
  State<MasterDataScreen> createState() => _MasterDataScreenState();
}

class _MasterDataScreenState extends State<MasterDataScreen> {
  late final CatalogService _service;
  List<_MasterItem> _items = const [];
  bool _isLoading = true;
  String? _errorMessage;

  bool get _isCategory => widget.kind == MasterDataKind.category;
  String get _title => _isCategory ? 'Kategori' : 'Satuan';
  bool get _canManage => widget.authService.hasPermission(
    _isCategory ? 'categories.manage' : 'units.manage',
  );

  @override
  void initState() {
    super.initState();
    _service = CatalogService(widget.authService);
    _loadItems();
  }

  Future<void> _loadItems() async {
    setState(() {
      _isLoading = true;
      _errorMessage = null;
    });

    try {
      if (_isCategory) {
        final categories = await _service.getCategories();
        _items = categories
            .map((item) => _MasterItem(id: item.id, name: item.name))
            .toList();
      } else {
        final units = await _service.getUnits();
        _items = units
            .map(
              (item) => _MasterItem(
                id: item.id,
                name: item.name,
                abbreviation: item.abbreviation,
              ),
            )
            .toList();
      }
      if (mounted) setState(() {});
    } catch (error) {
      if (mounted) setState(() => _errorMessage = error.toString());
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  Future<void> _showEditor([_MasterItem? item]) async {
    final nameController = TextEditingController(text: item?.name);
    final abbreviationController = TextEditingController(
      text: item?.abbreviation,
    );
    String? dialogError;
    var saving = false;

    final changed = await showDialog<bool>(
      context: context,
      barrierDismissible: false,
      builder: (dialogContext) => StatefulBuilder(
        builder: (context, setDialogState) => AlertDialog(
          title: Text('${item == null ? 'Tambah' : 'Edit'} $_title'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextField(
                controller: nameController,
                autofocus: true,
                decoration: const InputDecoration(labelText: 'Nama'),
              ),
              if (!_isCategory) ...[
                const SizedBox(height: 12),
                TextField(
                  controller: abbreviationController,
                  decoration: const InputDecoration(labelText: 'Singkatan'),
                ),
              ],
              if (dialogError != null) ...[
                const SizedBox(height: 12),
                Text(
                  dialogError!,
                  style: TextStyle(color: Theme.of(context).colorScheme.error),
                ),
              ],
            ],
          ),
          actions: [
            TextButton(
              onPressed: saving
                  ? null
                  : () => Navigator.pop(dialogContext, false),
              child: const Text('Batal'),
            ),
            FilledButton(
              onPressed: saving
                  ? null
                  : () async {
                      final name = nameController.text.trim();
                      if (name.isEmpty) {
                        setDialogState(() => dialogError = 'Nama wajib diisi');
                        return;
                      }

                      setDialogState(() {
                        saving = true;
                        dialogError = null;
                      });
                      try {
                        final abbreviation = abbreviationController.text.trim();
                        if (_isCategory) {
                          if (item == null) {
                            await _service.createCategory(name);
                          } else {
                            await _service.updateCategory(item.id, name);
                          }
                        } else if (item == null) {
                          await _service.createUnit(
                            name,
                            abbreviation.isEmpty ? null : abbreviation,
                          );
                        } else {
                          await _service.updateUnit(
                            item.id,
                            name,
                            abbreviation.isEmpty ? null : abbreviation,
                          );
                        }
                        if (dialogContext.mounted) {
                          Navigator.pop(dialogContext, true);
                        }
                      } catch (error) {
                        setDialogState(() {
                          saving = false;
                          dialogError = error.toString();
                        });
                      }
                    },
              child: saving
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

    nameController.dispose();
    abbreviationController.dispose();
    if (changed == true) await _loadItems();
  }

  Future<void> _delete(_MasterItem item) async {
    try {
      if (_isCategory) {
        await _service.deleteCategory(item.id);
      } else {
        await _service.deleteUnit(item.id);
      }
      await _loadItems();
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(error.toString())));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(_title)),
      floatingActionButton: _canManage
          ? FloatingActionButton(
              onPressed: _isLoading ? null : () => _showEditor(),
              child: const Icon(Icons.add),
            )
          : null,
      body: RefreshIndicator(onRefresh: _loadItems, child: _buildBody()),
    );
  }

  Widget _buildBody() {
    if (_isLoading) return const Center(child: CircularProgressIndicator());
    if (_errorMessage != null) {
      return ListView(
        children: [
          const SizedBox(height: 120),
          Text(_errorMessage!, textAlign: TextAlign.center),
          TextButton(onPressed: _loadItems, child: const Text('Coba lagi')),
        ],
      );
    }
    if (_items.isEmpty) {
      return ListView(
        children: [
          const SizedBox(height: 120),
          Text(
            'Belum ada ${_title.toLowerCase()}.',
            textAlign: TextAlign.center,
          ),
        ],
      );
    }

    return ListView.separated(
      padding: const EdgeInsets.all(16),
      itemCount: _items.length,
      separatorBuilder: (_, _) => const Divider(),
      itemBuilder: (context, index) {
        final item = _items[index];
        return ListTile(
          title: Text(item.name),
          subtitle: item.abbreviation == null ? null : Text(item.abbreviation!),
          onTap: _canManage ? () => _showEditor(item) : null,
          trailing: _canManage
              ? PopupMenuButton<String>(
                  onSelected: (value) {
                    if (value == 'edit') _showEditor(item);
                    if (value == 'delete') _delete(item);
                  },
                  itemBuilder: (_) => const [
                    PopupMenuItem(value: 'edit', child: Text('Edit')),
                    PopupMenuItem(value: 'delete', child: Text('Hapus')),
                  ],
                )
              : null,
        );
      },
    );
  }
}

class _MasterItem {
  const _MasterItem({required this.id, required this.name, this.abbreviation});

  final int id;
  final String name;
  final String? abbreviation;
}
