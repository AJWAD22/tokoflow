import 'package:flutter/material.dart';

import '../models/business_role.dart';
import '../models/employee.dart';
import '../models/branch.dart';
import '../services/management_service.dart';

class EmployeeFormScreen extends StatefulWidget {
  const EmployeeFormScreen({
    super.key,
    required this.managementService,
    this.employee,
  });

  final ManagementService managementService;
  final Employee? employee;

  @override
  State<EmployeeFormScreen> createState() => _EmployeeFormScreenState();
}

class _EmployeeFormScreenState extends State<EmployeeFormScreen> {
  final _formKey = GlobalKey<FormState>();
  late final TextEditingController _nameController;
  late final TextEditingController _emailController;
  final _passwordController = TextEditingController();
  List<BusinessRole> _roles = const [];
  List<Branch> _branches = const [];
  int? _roleId;
  int? _branchId;
  bool _isActive = true;
  bool _isLoading = true;
  bool _isSaving = false;
  String? _errorMessage;

  bool get _isEditing => widget.employee != null;

  @override
  void initState() {
    super.initState();
    _nameController = TextEditingController(text: widget.employee?.name);
    _emailController = TextEditingController(text: widget.employee?.email);
    _roleId = widget.employee?.role.id;
    _branchId = widget.employee?.branch?.id;
    _isActive = widget.employee?.isActive ?? true;
    _loadRoles();
  }

  @override
  void dispose() {
    _nameController.dispose();
    _emailController.dispose();
    _passwordController.dispose();
    super.dispose();
  }

  Future<void> _loadRoles() async {
    try {
      final results = await Future.wait([
        widget.managementService.getRoles(),
        widget.managementService.getBranches(),
      ]);
      final roles = results[0] as List<BusinessRole>;
      final branches = results[1] as List<Branch>;
      if (mounted) {
        setState(() {
          _roles = roles;
          _branches = branches;
          _roleId ??= roles.firstOrNull?.id;
          _branchId ??= branches.firstOrNull?.id;
        });
      }
    } catch (error) {
      if (mounted) setState(() => _errorMessage = error.toString());
    } finally {
      if (mounted) setState(() => _isLoading = false);
    }
  }

  Future<void> _save() async {
    if (!_formKey.currentState!.validate() ||
        _roleId == null ||
        _branchId == null) {
      return;
    }

    setState(() {
      _isSaving = true;
      _errorMessage = null;
    });

    try {
      if (_isEditing) {
        await widget.managementService.updateEmployee(
          id: widget.employee!.id,
          name: _nameController.text.trim(),
          email: _emailController.text.trim(),
          roleId: _roleId!,
          isActive: _isActive,
          branchId: _branchId!,
        );
      } else {
        await widget.managementService.createEmployee(
          name: _nameController.text.trim(),
          email: _emailController.text.trim(),
          password: _passwordController.text,
          roleId: _roleId!,
          branchId: _branchId!,
        );
      }

      if (mounted) Navigator.pop(context, true);
    } catch (error) {
      if (mounted) setState(() => _errorMessage = error.toString());
    } finally {
      if (mounted) setState(() => _isSaving = false);
    }
  }

  String? _required(String? value) {
    return value == null || value.trim().isEmpty ? 'Wajib diisi' : null;
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(_isEditing ? 'Edit Pegawai' : 'Tambah Pegawai'),
      ),
      body: _isLoading
          ? const Center(child: CircularProgressIndicator())
          : SingleChildScrollView(
              padding: const EdgeInsets.all(24),
              child: Form(
                key: _formKey,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    TextFormField(
                      controller: _nameController,
                      decoration: const InputDecoration(labelText: 'Nama'),
                      validator: _required,
                    ),
                    const SizedBox(height: 12),
                    TextFormField(
                      controller: _emailController,
                      keyboardType: TextInputType.emailAddress,
                      decoration: const InputDecoration(labelText: 'Email'),
                      validator: _required,
                    ),
                    if (!_isEditing) ...[
                      const SizedBox(height: 12),
                      TextFormField(
                        controller: _passwordController,
                        obscureText: true,
                        decoration: const InputDecoration(
                          labelText: 'Password',
                        ),
                        validator: (value) => value == null || value.length < 8
                            ? 'Password minimal 8 karakter'
                            : null,
                      ),
                    ],
                    const SizedBox(height: 12),
                    if (_roles.isEmpty)
                      const Text(
                        'Buat role terlebih dahulu sebelum menambah pegawai.',
                      )
                    else
                      DropdownButtonFormField<int>(
                        initialValue: _roleId,
                        decoration: const InputDecoration(labelText: 'Role'),
                        items: _roles
                            .map(
                              (role) => DropdownMenuItem(
                                value: role.id,
                                child: Text(role.name),
                              ),
                            )
                            .toList(),
                        onChanged: _isSaving
                            ? null
                            : (value) => setState(() => _roleId = value),
                        validator: (value) =>
                            value == null ? 'Role wajib dipilih' : null,
                      ),
                    if (_isEditing) ...[
                      const SizedBox(height: 12),
                      SwitchListTile(
                        contentPadding: EdgeInsets.zero,
                        title: const Text('Pegawai aktif'),
                        value: _isActive,
                        onChanged: _isSaving
                            ? null
                            : (value) => setState(() => _isActive = value),
                      ),
                    ],
                    const SizedBox(height: 12),
                    DropdownButtonFormField<int>(
                      initialValue: _branchId,
                      decoration: const InputDecoration(labelText: 'Cabang'),
                      items: _branches
                          .map(
                            (branch) => DropdownMenuItem(
                              value: branch.id,
                              child: Text(branch.name),
                            ),
                          )
                          .toList(),
                      onChanged: _isSaving
                          ? null
                          : (value) => setState(() => _branchId = value),
                      validator: (value) =>
                          value == null ? 'Cabang wajib dipilih' : null,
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
                      onPressed: _isSaving || _roles.isEmpty ? null : _save,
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
            ),
    );
  }
}
