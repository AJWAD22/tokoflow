import 'dart:io';

import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../models/business.dart';
import '../models/business_role.dart';
import '../models/branch.dart';
import '../models/owner.dart';
import 'api_service.dart';

class AuthService {
  AuthService({ApiService? apiService, FlutterSecureStorage? storage})
    : _apiService = apiService ?? ApiService(),
      _storage = storage ?? const FlutterSecureStorage();

  static const _tokenKey = 'auth_token';
  static const _branchKey = 'active_branch_id';

  final ApiService _apiService;
  final FlutterSecureStorage _storage;

  String? _token;
  Owner? _owner;
  Business? _business;
  bool _isOwner = false;
  BusinessRole? _role;
  List<String> _permissions = const [];
  List<Branch> _branches = const [];
  int? _selectedBranchId;
  Future<void> Function()? onSessionExpired;

  Owner? get owner => _owner;
  Business? get business => _business;
  bool get isOwner => _isOwner;
  BusinessRole? get role => _role;
  List<String> get permissions => List.unmodifiable(_permissions);
  List<Branch> get branches => List.unmodifiable(_branches);
  int? get selectedBranchId => _selectedBranchId;
  Branch? get selectedBranch => _selectedBranchId == null
      ? null
      : _branches.where((branch) => branch.id == _selectedBranchId).firstOrNull;

  bool hasPermission(String permission) {
    return _isOwner ||
        _permissions.contains('*') ||
        _permissions.contains(permission);
  }

  Future<void> register({
    required String name,
    required String email,
    required String password,
    required String passwordConfirmation,
    required String businessName,
  }) async {
    final response = await _apiService.post(
      '/register',
      body: {
        'name': name,
        'email': email,
        'password': password,
        'password_confirmation': passwordConfirmation,
        'business_name': businessName,
      },
    );
    await _saveAuthentication(response);
  }

  Future<void> login({required String email, required String password}) async {
    final response = await _apiService.post(
      '/login',
      body: {'email': email, 'password': password},
    );
    await _saveAuthentication(response);
  }

  Future<bool> restoreSession() async {
    final storedToken = await _storage.read(key: _tokenKey);
    if (storedToken == null || storedToken.isEmpty) {
      return false;
    }

    try {
      final response = await _apiService.get('/me', token: storedToken);
      final data = Map<String, dynamic>.from(response['data'] as Map);
      _token = storedToken;
      _setProfile(data);
      await _restoreBranchChoice();
      return true;
    } on ApiException catch (error) {
      if (error.statusCode == HttpStatus.unauthorized) {
        await _clearLocalSession();
        return false;
      }
      rethrow;
    }
  }

  Future<void> logout() async {
    try {
      if (_token != null) {
        await _apiService.post('/logout', token: _token);
      }
    } on ApiException {
      // Local logout must still succeed when the server is unreachable.
    }

    await _clearLocalSession();
  }

  Future<Map<String, dynamic>> authorizedGet(String path) {
    return _authorized(
      () =>
          _apiService.get(path, token: _requiredToken, headers: _branchHeaders),
    );
  }

  Future<Map<String, dynamic>> authorizedPost(
    String path,
    Map<String, dynamic> body,
  ) {
    return _authorized(
      () => _apiService.post(
        path,
        body: body,
        token: _requiredToken,
        headers: _branchHeaders,
      ),
    );
  }

  Future<Map<String, dynamic>> authorizedPut(
    String path,
    Map<String, dynamic> body,
  ) {
    return _authorized(
      () => _apiService.put(
        path,
        body: body,
        token: _requiredToken,
        headers: _branchHeaders,
      ),
    );
  }

  Future<Map<String, dynamic>> authorizedDelete(String path) {
    return _authorized(
      () => _apiService.delete(
        path,
        token: _requiredToken,
        headers: _branchHeaders,
      ),
    );
  }

  String get _requiredToken {
    final token = _token;
    if (token == null) {
      throw const ApiException('Sesi login tidak tersedia', statusCode: 401);
    }
    return token;
  }

  Future<void> _saveAuthentication(Map<String, dynamic> response) async {
    final data = Map<String, dynamic>.from(response['data'] as Map);
    _token = data['token'] as String;
    _setProfile(data);
    await _storage.write(key: _tokenKey, value: _token);
    await _restoreBranchChoice();
  }

  void _setProfile(Map<String, dynamic> data) {
    _owner = Owner.fromJson(Map<String, dynamic>.from(data['user'] as Map));
    _business = Business.fromJson(
      Map<String, dynamic>.from(data['business'] as Map),
    );
    _isOwner = data['is_owner'] as bool? ?? false;
    _role = data['role'] == null
        ? null
        : BusinessRole.fromJson(Map<String, dynamic>.from(data['role'] as Map));
    _permissions = (data['permissions'] as List<dynamic>? ?? []).cast<String>();
    _branches = (data['branches'] as List<dynamic>? ?? [])
        .map((item) => Branch.fromJson(Map<String, dynamic>.from(item as Map)))
        .where((branch) => branch.isActive)
        .toList();
  }

  Future<void> _clearLocalSession() async {
    _token = null;
    _owner = null;
    _business = null;
    _isOwner = false;
    _role = null;
    _permissions = const [];
    _branches = const [];
    _selectedBranchId = null;
    await _storage.delete(key: _tokenKey);
    await _storage.delete(key: _branchKey);
  }

  Map<String, String>? get _branchHeaders => _selectedBranchId == null
      ? null
      : {'X-Branch-Id': _selectedBranchId.toString()};

  Future<void> selectBranch(int? branchId) async {
    if (branchId != null && !_branches.any((branch) => branch.id == branchId)) {
      return;
    }
    _selectedBranchId = branchId;
    if (branchId == null) {
      await _storage.delete(key: _branchKey);
    } else {
      await _storage.write(key: _branchKey, value: branchId.toString());
    }
  }

  Future<void> refreshProfile() async {
    final response = await _apiService.get(
      '/me',
      token: _requiredToken,
      headers: _branchHeaders,
    );
    _setProfile(Map<String, dynamic>.from(response['data'] as Map));
    await _restoreBranchChoice();
  }

  Future<int?> ensureOperationalBranch() async {
    if (_selectedBranchId != null) return _selectedBranchId;
    if (_branches.isEmpty) return null;
    await selectBranch(_branches.first.id);
    return _selectedBranchId;
  }

  Future<void> _restoreBranchChoice() async {
    final stored = int.tryParse(await _storage.read(key: _branchKey) ?? '');
    if (stored != null && _branches.any((branch) => branch.id == stored)) {
      _selectedBranchId = stored;
    } else if (!_isOwner && _branches.isNotEmpty) {
      _selectedBranchId = _branches.first.id;
    } else {
      _selectedBranchId = null;
    }
  }

  Future<Map<String, dynamic>> _authorized(
    Future<Map<String, dynamic>> Function() request,
  ) async {
    try {
      return await request();
    } on ApiException catch (error) {
      if (error.statusCode == HttpStatus.unauthorized) {
        await _clearLocalSession();
        await onSessionExpired?.call();
      }
      rethrow;
    }
  }
}
