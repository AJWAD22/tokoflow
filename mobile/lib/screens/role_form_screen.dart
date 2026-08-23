import 'package:flutter/material.dart';

import '../models/business_role.dart';
import '../services/management_service.dart';

class RoleFormScreen extends StatefulWidget {
  const RoleFormScreen({super.key, required this.managementService, this.role});

  final ManagementService managementService;
  final BusinessRole? role;

  @override
  State<RoleFormScreen> createState() => _RoleFormScreenState();
}

class _RoleFormScreenState extends State<RoleFormScreen> {
  final _formKey = GlobalKey<FormState>();
  late final TextEditingController _nameController;
  late final TextEditingController _descriptionController;
  List<String> _availablePermissions = const [];
  late final Set<String> _selectedPermissions;
  bool _isLoading = true;
  bool _isSaving = false;
  String? _errorMessage;

  bool get _isEditing => widget.role != null;

  @override
  void initState() {
    super.initState();
    _nameController = TextEditingController(text: widget.role?.name);
    _descriptionController = TextEditingController(
      text: widget.role?.description,
    );
    _selectedPermissions = {...?widget.role?.permissions};
    _loadPermissions();
  }

  @override
  void dispose() {
    _nameController.dispose();
    _descriptionController.dispose();
    super.dispose();
  }

  Future<void> _loadPermissions() async {
    try {
      final permissions = await widget.managementService.getPermissions();
      if (mounted) setState(() => _availablePermissions = permissions);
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

    try {
      if (_isEditing) {
        await widget.managementService.updateRole(
          id: widget.role!.id,
          name: _nameController.text.trim(),
          description: _descriptionController.text.trim().isEmpty
              ? null
              : _descriptionController.text.trim(),
          permissions: _selectedPermissions.toList(),
        );
      } else {
        await widget.managementService.createRole(
          name: _nameController.text.trim(),
          description: _descriptionController.text.trim().isEmpty
              ? null
              : _descriptionController.text.trim(),
          permissions: _selectedPermissions.toList(),
        );
      }

      if (mounted) Navigator.pop(context, true);
    } catch (error) {
      if (mounted) setState(() => _errorMessage = error.toString());
    } finally {
      if (mounted) setState(() => _isSaving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(_isEditing ? 'Edit Role' : 'Tambah Role')),
      body: _isLoading
          ? const Center(child: CircularProgressIndicator())
          : Form(
              key: _formKey,
              child: ListView(
                padding: const EdgeInsets.all(24),
                children: [
                  TextFormField(
                    controller: _nameController,
                    decoration: const InputDecoration(labelText: 'Nama role'),
                    validator: (value) => value == null || value.trim().isEmpty
                        ? 'Nama role wajib diisi'
                        : null,
                  ),
                  const SizedBox(height: 12),
                  TextFormField(
                    controller: _descriptionController,
                    decoration: const InputDecoration(labelText: 'Deskripsi'),
                    maxLines: 2,
                  ),
                  const SizedBox(height: 20),
                  Text(
                    'Hak Akses',
                    style: Theme.of(context).textTheme.titleMedium,
                  ),
                  const SizedBox(height: 8),
                  ..._availablePermissions.map(
                    (permission) => CheckboxListTile(
                      contentPadding: EdgeInsets.zero,
                      title: Text(permission),
                      value: _selectedPermissions.contains(permission),
                      onChanged: _isSaving
                          ? null
                          : (selected) {
                              setState(() {
                                if (selected == true) {
                                  _selectedPermissions.add(permission);
                                } else {
                                  _selectedPermissions.remove(permission);
                                }
                              });
                            },
                    ),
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
}
