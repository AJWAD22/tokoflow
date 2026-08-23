import 'package:flutter/material.dart';

import 'core/app_router.dart';
import 'core/app_theme.dart';
import 'services/auth_service.dart';

void main() {
  runApp(TokoFlowApp());
}

class TokoFlowApp extends StatelessWidget {
  TokoFlowApp({super.key, AuthService? authService})
    : authService = authService ?? AuthService() {
    this.authService.onSessionExpired = () async {
      navigatorKey.currentState?.pushNamedAndRemoveUntil(
        AppRouter.login,
        (_) => false,
      );
    };
  }

  final AuthService authService;
  final GlobalKey<NavigatorState> navigatorKey = GlobalKey<NavigatorState>();

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      navigatorKey: navigatorKey,
      title: 'TokoFlow',
      debugShowCheckedModeBanner: false,
      theme: AppTheme.light,
      initialRoute: AppRouter.splash,
      routes: AppRouter.routes(authService),
    );
  }
}
