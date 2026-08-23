import 'package:flutter/material.dart';

import '../models/business_role.dart';
import '../services/auth_service.dart';
import '../services/management_service.dart';
import 'role_form_screen.dart';

class RoleListScreen extends StatefulWidget {
  const RoleListScreen({super.key, required this.authService});

  final AuthService authService;

  @override
  State<RoleListScreen> createState() => _RoleListScreenState();
}

class _RoleListScreenState extends State<RoleListScreen> {
  late final ManagementService _service;
  List<BusinessRole> _roles = const [];
  bool _isLoading = true;
  String? _errorMessage;

  @override
  void initState() {
    super.initState();
    _service = ManagementService(widget.authService);
    _loadRoles();
  }

  Future<void> _loadRoles() async {
    setState(() {
      _isLoading = true;
      _errorMessage = null;
    });
    try {
      final roles = await _service.getRoles();
      if (mounted) setState(() => _roles = roles);
    } catch (error) {
      if (mounted) setState(() => _errorMessage = error.toString());
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  Future<void> _openForm([BusinessRole? role]) async {
    final changed = await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        builder: (_) => RoleFormScreen(managementService: _service, role: role),
      ),
    );
    if (changed == true) await _loadRoles();
  }

  Future<void> _deleteRole(BusinessRole role) async {
    try {
      await _service.deleteRole(role.id);
      await _loadRoles();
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
      appBar: AppBar(title: const Text('Role & Hak Akses')),
      floatingActionButton: FloatingActionButton(
        onPressed: _isLoading ? null : () => _openForm(),
        child: const Icon(Icons.add),
      ),
      body: RefreshIndicator(onRefresh: _loadRoles, child: _buildBody()),
    );
  }

  Widget _buildBody() {
    if (_isLoading) return const Center(child: CircularProgressIndicator());
    if (_errorMessage != null) {
      return ListView(
        children: [
          const SizedBox(height: 120),
          Text(_errorMessage!, textAlign: TextAlign.center),
          TextButton(onPressed: _loadRoles, child: const Text('Coba lagi')),
        ],
      );
    }
    if (_roles.isEmpty) {
      return ListView(
        children: const [
          SizedBox(height: 120),
          Text('Belum ada role.', textAlign: TextAlign.center),
        ],
      );
    }

    return ListView.separated(
      padding: const EdgeInsets.all(16),
      itemCount: _roles.length,
      separatorBuilder: (_, _) => const Divider(),
      itemBuilder: (context, index) {
        final role = _roles[index];
        return ListTile(
          title: Text(role.name),
          subtitle: Text('${role.permissions.length} permission'),
          onTap: () => _openForm(role),
          trailing: PopupMenuButton<String>(
            onSelected: (value) {
              if (value == 'edit') _openForm(role);
              if (value == 'delete') _deleteRole(role);
            },
            itemBuilder: (_) => const [
              PopupMenuItem(value: 'edit', child: Text('Edit')),
              PopupMenuItem(value: 'delete', child: Text('Hapus')),
            ],
          ),
        );
      },
    );
  }
}
