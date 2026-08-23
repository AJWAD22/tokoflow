import 'package:flutter_test/flutter_test.dart';
import 'package:tokoflow/main.dart';
import 'package:tokoflow/services/auth_service.dart';
import 'package:tokoflow/screens/home_screen.dart';
import 'package:tokoflow/models/business.dart';
import 'package:tokoflow/models/owner.dart';
import 'package:tokoflow/core/formatters.dart';
import 'package:tokoflow/core/app_router.dart';
import 'package:flutter/material.dart';

class SignedOutAuthService extends AuthService {
  @override
  Future<bool> restoreSession() async => false;
}

class CashierDashboardAuthService extends AuthService {
  @override
  bool get isOwner => false;
  @override
  Owner? get owner =>
      const Owner(id: 2, name: 'Budi', email: 'budi@example.com');
  @override
  Business? get business => const Business(id: 1, name: 'Toko Berkah');
  @override
  bool hasPermission(String permission) =>
      const {'sales.create', 'reports.view'}.contains(permission);
  @override
  Future<Map<String, dynamic>> authorizedGet(String path) async => {
    'success': true,
    'data': {
      'sales_total': '3000.00',
      'sales_count': 1,
      'expenses_total': '0.00',
      'returns_total': '0.00',
      'low_stock_count': 2,
    },
  };
}

void main() {
  testWidgets('opens login when there is no saved session', (
    WidgetTester tester,
  ) async {
    await tester.pumpWidget(TokoFlowApp(authService: SignedOutAuthService()));
    await tester.pumpAndSettle();

    expect(find.text('TokoFlow'), findsOneWidget);
    expect(find.byType(Image), findsOneWidget);
    expect(find.text('Login ke TokoFlow'), findsOneWidget);
    expect(find.text('Belum punya akun? Daftar sebagai owner'), findsOneWidget);
  });

  testWidgets('dashboard navigation follows permissions and hides profit', (
    tester,
  ) async {
    await tester.pumpWidget(
      MaterialApp(home: HomeScreen(authService: CashierDashboardAuthService())),
    );
    await tester.pumpAndSettle();

    expect(find.text('Kasir'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('Laporan'), 250);
    expect(find.text('Laporan'), findsOneWidget);
    expect(find.text('Perkiraan laba'), findsNothing);
    expect(find.text('Pegawai'), findsNothing);
    expect(find.text('Rp3.000'), findsOneWidget);
  });

  testWidgets('protected route rejects a signed-out session', (tester) async {
    final auth = SignedOutAuthService();
    final routes = AppRouter.routes(auth);
    await tester.pumpWidget(
      MaterialApp(
        home: Builder(
          builder: (context) => routes[AppRouter.products]!(context),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Akses dibatasi'), findsOneWidget);
    expect(find.text('Menu tidak tersedia'), findsOneWidget);
  });

  test('formats Rupiah and quantities centrally', () {
    expect(formatRupiah('1250000'), 'Rp1.250.000');
    expect(formatQuantity('1.000'), '1');
    expect(formatQuantity('1.500'), '1.5');
  });
}
