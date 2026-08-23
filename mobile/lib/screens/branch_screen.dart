import 'package:flutter/material.dart';

import '../services/auth_service.dart';
import '../widgets/app_states.dart';

class BranchScreen extends StatefulWidget {
  const BranchScreen({super.key, required this.authService});
  final AuthService authService;
  @override
  State<BranchScreen> createState() => _BranchScreenState();
}

class _BranchScreenState extends State<BranchScreen> {
  List<dynamic> _branches = const [];
  bool _loading = true;
  String? _error;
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
      final response = await widget.authService.authorizedGet('/branches');
      if (mounted) {
        setState(
          () => _branches =
              Map<String, dynamic>.from(response['data'] as Map)['branches']
                  as List<dynamic>,
        );
      }
    } catch (error) {
      if (mounted) setState(() => _error = error.toString());
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _form([Map<String, dynamic>? branch]) async {
    final name = TextEditingController(text: branch?['name']?.toString());
    final code = TextEditingController(text: branch?['code']?.toString());
    final save = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(branch == null ? 'Tambah Cabang' : 'Edit Cabang'),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextField(
                controller: name,
                decoration: const InputDecoration(labelText: 'Nama cabang'),
              ),
              TextField(
                controller: code,
                decoration: const InputDecoration(labelText: 'Kode (opsional)'),
              ),
            ],
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Batal'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Simpan'),
          ),
        ],
      ),
    );
    if (save != true || name.text.trim().isEmpty) return;
    try {
      final body = {
        'name': name.text.trim(),
        'code': code.text.trim().isEmpty ? null : code.text.trim(),
      };
      if (branch == null) {
        await widget.authService.authorizedPost('/branches', body);
      } else {
        await widget.authService.authorizedPut(
          '/branches/${branch['id']}',
          body,
        );
      }
      await widget.authService.refreshProfile();
      await _load();
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(error.toString())));
      }
    }
  }

  Future<void> _disable(Map<String, dynamic> branch) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Nonaktifkan cabang?'),
        content: Text(
          '${branch['name']} tidak dapat dipakai untuk transaksi baru. Data historis tetap tersimpan.',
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
      await widget.authService.authorizedDelete('/branches/${branch['id']}');
      await widget.authService.refreshProfile();
      await _load();
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(error.toString())));
      }
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Cabang')),
    floatingActionButton: FloatingActionButton.extended(
      onPressed: _loading ? null : () => _form(),
      icon: const Icon(Icons.add),
      label: const Text('Tambah'),
    ),
    body: _loading
        ? const AppLoadingState(label: 'Memuat cabang...')
        : _error != null
        ? AppErrorState(message: _error!, onRetry: _load)
        : _branches.isEmpty
        ? const AppEmptyState(
            icon: Icons.store_outlined,
            title: 'Belum ada cabang',
            message: 'Tambahkan cabang pertama untuk mulai mengatur operasional toko.',
          )
        : RefreshIndicator(
            onRefresh: _load,
            child: ListView.builder(
              itemCount: _branches.length,
              itemBuilder: (_, index) {
                final branch = Map<String, dynamic>.from(
                  _branches[index] as Map,
                );
                final active = branch['is_active'] as bool? ?? true;
                return ListTile(
                  leading: Icon(active ? Icons.store : Icons.store_outlined),
                  title: Text(branch['name'].toString()),
                  subtitle: Text(
                    '${branch['code'] ?? 'Tanpa kode'}${active ? '' : ' · Nonaktif'}',
                  ),
                  onTap: () => _form(branch),
                  trailing: active
                      ? IconButton(
                          icon: const Icon(Icons.block),
                          tooltip: 'Nonaktifkan',
                          onPressed: () => _disable(branch),
                        )
                      : null,
                );
              },
            ),
          ),
  );
}
