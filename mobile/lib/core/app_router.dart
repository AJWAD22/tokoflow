import 'package:flutter/material.dart';

import '../screens/home_screen.dart';
import '../screens/cashier_screen.dart';
import '../screens/expense_screen.dart';
import '../screens/employee_list_screen.dart';
import '../screens/login_screen.dart';
import '../screens/inventory_list_screen.dart';
import '../screens/master_data_screen.dart';
import '../screens/product_list_screen.dart';
import '../screens/promotion_screen.dart';
import '../screens/register_screen.dart';
import '../screens/role_list_screen.dart';
import '../screens/sale_list_screen.dart';
import '../screens/splash_screen.dart';
import '../screens/report_screen.dart';
import '../screens/activity_log_screen.dart';
import '../screens/branch_screen.dart';
import '../services/auth_service.dart';
import '../widgets/app_states.dart';

abstract final class AppRouter {
  static const splash = '/';
  static const login = '/login';
  static const register = '/register';
  static const home = '/home';
  static const employees = '/employees';
  static const roles = '/roles';
  static const products = '/products';
  static const categories = '/categories';
  static const units = '/units';
  static const inventory = '/inventory';
  static const cashier = '/cashier';
  static const sales = '/sales';
  static const heldSales = '/sales/held';
  static const promotions = '/promotions';
  static const expenses = '/expenses';
  static const reports = '/reports';
  static const activity = '/activity';
  static const branches = '/branches';

  static Map<String, WidgetBuilder> routes(AuthService authService) => {
    splash: (_) => SplashScreen(authService: authService),
    login: (_) => LoginScreen(authService: authService),
    register: (_) => RegisterScreen(authService: authService),
    home: (_) =>
        _guard(authService, () => HomeScreen(authService: authService)),
    employees: (_) => _guard(
      authService,
      () => EmployeeListScreen(authService: authService),
      ownerOnly: true,
    ),
    roles: (_) => _guard(
      authService,
      () => RoleListScreen(authService: authService),
      ownerOnly: true,
    ),
    products: (_) => _guard(
      authService,
      () => ProductListScreen(authService: authService),
      permission: 'products.view',
    ),
    categories: (_) => _guard(
      authService,
      () => MasterDataScreen(
        authService: authService,
        kind: MasterDataKind.category,
      ),
      permission: 'categories.view',
    ),
    units: (_) => _guard(
      authService,
      () =>
          MasterDataScreen(authService: authService, kind: MasterDataKind.unit),
      permission: 'units.view',
    ),
    inventory: (_) => _guard(
      authService,
      () => InventoryListScreen(authService: authService),
      permission: 'inventory.view',
    ),
    cashier: (_) => _guard(
      authService,
      () => CashierScreen(authService: authService),
      permission: 'sales.create',
    ),
    sales: (_) => _guard(
      authService,
      () => SaleListScreen(authService: authService),
      permission: 'sales.view',
    ),
    heldSales: (_) => _guard(
      authService,
      () => SaleListScreen(authService: authService, heldOnly: true),
      permission: 'sales.view',
    ),
    promotions: (_) => _guard(
      authService,
      () => PromotionScreen(authService: authService),
      ownerOnly: true,
    ),
    expenses: (_) => _guard(
      authService,
      () => ExpenseScreen(authService: authService),
      permission: 'expenses.view',
    ),
    reports: (_) => _guard(
      authService,
      () => ReportScreen(authService: authService),
      permission: 'reports.view',
    ),
    activity: (_) => _guard(
      authService,
      () => ActivityLogScreen(authService: authService),
      permission: 'activity.view',
    ),
    branches: (_) => _guard(
      authService,
      () => BranchScreen(authService: authService),
      ownerOnly: true,
    ),
  };

  static Widget _guard(
    AuthService authService,
    Widget Function() builder, {
    String? permission,
    bool ownerOnly = false,
  }) {
    if (authService.owner == null) return const AppAccessDenied();
    if (ownerOnly && !authService.isOwner) return const AppAccessDenied();
    if (permission != null && !authService.hasPermission(permission)) {
      return const AppAccessDenied();
    }
    return builder();
  }
}
