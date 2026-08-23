import 'package:flutter/material.dart';

import '../core/app_assets.dart';
import '../core/app_router.dart';
import '../services/auth_service.dart';

class SplashScreen extends StatefulWidget {
  const SplashScreen({super.key, required this.authService});

  final AuthService authService;

  @override
  State<SplashScreen> createState() => _SplashScreenState();
}

class _SplashScreenState extends State<SplashScreen> {
  String? _errorMessage;

  @override
  void initState() {
    super.initState();
    _restoreSession();
  }

  Future<void> _restoreSession() async {
    setState(() => _errorMessage = null);
    try {
      final isAuthenticated = await widget.authService.restoreSession();
      if (!mounted) return;
      Navigator.of(context).pushReplacementNamed(
        isAuthenticated ? AppRouter.home : AppRouter.login,
      );
    } catch (_) {
      if (mounted) {
        setState(() => _errorMessage = 'Tidak dapat terhubung ke server.');
      }
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    body: DecoratedBox(
      decoration: const BoxDecoration(
        gradient: LinearGradient(
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
          colors: [Color(0xFF1688F8), Color(0xFF0759DA), Color(0xFF062F92)],
        ),
      ),
      child: Stack(
        fit: StackFit.expand,
        children: [
          const Positioned(
            left: -110,
            right: -30,
            bottom: -145,
            height: 260,
            child: DecoratedBox(
              decoration: BoxDecoration(
                color: Color(0x2417A8FF),
                shape: BoxShape.circle,
              ),
            ),
          ),
          SafeArea(
            child: Center(
              child: Padding(
                padding: const EdgeInsets.all(28),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    ClipRRect(
                      borderRadius: BorderRadius.circular(34),
                      child: Image.asset(
                        AppAssets.logo,
                        width: 132,
                        height: 132,
                        fit: BoxFit.cover,
                      ),
                    ),
                    const SizedBox(height: 22),
                    const Text(
                      'TokoFlow',
                      style: TextStyle(
                        color: Colors.white,
                        fontSize: 34,
                        fontWeight: FontWeight.w900,
                        letterSpacing: -0.8,
                      ),
                    ),
                    const SizedBox(height: 5),
                    const Text(
                      'Sistem POS Multi-Cabang',
                      style: TextStyle(color: Color(0xFFDDEBFF), fontSize: 14),
                    ),
                    const SizedBox(height: 34),
                    if (_errorMessage == null)
                      const SizedBox.square(
                        dimension: 24,
                        child: CircularProgressIndicator(
                          color: Colors.white,
                          strokeWidth: 2.4,
                        ),
                      )
                    else ...[
                      Container(
                        padding: const EdgeInsets.all(14),
                        decoration: BoxDecoration(
                          color: Colors.white,
                          borderRadius: BorderRadius.circular(14),
                        ),
                        child: Column(
                          children: [
                            Text(
                              _errorMessage!,
                              textAlign: TextAlign.center,
                              style: const TextStyle(color: Color(0xFF0F172A)),
                            ),
                            const SizedBox(height: 8),
                            TextButton(
                              onPressed: _restoreSession,
                              child: const Text('Coba lagi'),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ],
                ),
              ),
            ),
          ),
        ],
      ),
    ),
  );
}
