import 'package:flutter/material.dart';

import '../models/employee.dart';
import '../services/auth_service.dart';
import '../services/management_service.dart';
import 'employee_form_screen.dart';

class EmployeeListScreen extends StatefulWidget {
  const EmployeeListScreen({super.key, required this.authService});

  final AuthService authService;

  @override
  State<EmployeeListScreen> createState() => _EmployeeListScreenState();
}

class _EmployeeListScreenState extends State<EmployeeListScreen> {
  late final ManagementService _service;
  List<Employee> _employees = const [];
  bool _isLoading = true;
  String? _errorMessage;

  @override
  void initState() {
    super.initState();
    _service = ManagementService(widget.authService);
    _loadEmployees();
  }

  Future<void> _loadEmployees() async {
    setState(() {
      _isLoading = true;
      _errorMessage = null;
    });

    try {
      final employees = await _service.getEmployees();
      if (mounted) setState(() => _employees = employees);
    } catch (error) {
      if (mounted) setState(() => _errorMessage = error.toString());
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  Future<void> _openForm([Employee? employee]) async {
    final changed = await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        builder: (_) =>
            EmployeeFormScreen(managementService: _service, employee: employee),
      ),
    );

    if (changed == true) await _loadEmployees();
  }

  Future<void> _deactivate(Employee employee) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Nonaktifkan pegawai?'),
        content: Text('${employee.name} tidak akan dapat login.'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Batal'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Nonaktifkan'),
          ),
        ],
      ),
    );

    if (confirmed != true) return;

    try {
      await _service.deactivateEmployee(employee.id);
      await _loadEmployees();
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
      appBar: AppBar(title: const Text('Pegawai')),
      floatingActionButton: FloatingActionButton(
        onPressed: _isLoading ? null : () => _openForm(),
        child: const Icon(Icons.add),
      ),
      body: RefreshIndicator(onRefresh: _loadEmployees, child: _buildBody()),
    );
  }

  Widget _buildBody() {
    if (_isLoading) {
      return const Center(child: CircularProgressIndicator());
    }

    if (_errorMessage != null) {
      return ListView(
        children: [
          const SizedBox(height: 120),
          Text(_errorMessage!, textAlign: TextAlign.center),
          TextButton(onPressed: _loadEmployees, child: const Text('Coba lagi')),
        ],
      );
    }

    if (_employees.isEmpty) {
      return ListView(
        children: const [
          SizedBox(height: 120),
          Text('Belum ada pegawai.', textAlign: TextAlign.center),
        ],
      );
    }

    return ListView.separated(
      padding: const EdgeInsets.all(16),
      itemCount: _employees.length,
      separatorBuilder: (_, _) => const Divider(),
      itemBuilder: (context, index) {
        final employee = _employees[index];
        return ListTile(
          leading: CircleAvatar(child: Text(employee.name.characters.first)),
          title: Text(employee.name),
          subtitle: Text(
            '${employee.role.name} • ${employee.isActive ? 'Aktif' : 'Nonaktif'}\n${employee.email}',
          ),
          isThreeLine: true,
          onTap: () => _openForm(employee),
          trailing: PopupMenuButton<String>(
            onSelected: (value) {
              if (value == 'edit') _openForm(employee);
              if (value == 'deactivate') _deactivate(employee);
            },
            itemBuilder: (_) => [
              const PopupMenuItem(value: 'edit', child: Text('Edit')),
              if (employee.isActive)
                const PopupMenuItem(
                  value: 'deactivate',
                  child: Text('Nonaktifkan'),
                ),
            ],
          ),
        );
      },
    );
  }
}
