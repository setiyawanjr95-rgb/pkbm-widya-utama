import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import 'core/theme.dart';
import 'data/repository.dart';
import 'screens/login_screen.dart';
import 'screens/splash_screen.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  SystemChrome.setPreferredOrientations([DeviceOrientation.portraitUp]);
  runApp(const PkbmApp());
}

class PkbmApp extends StatelessWidget {
  const PkbmApp({super.key});

  @override
  Widget build(BuildContext context) {
    // Token ditolak server (401): tutup semua layar dan kembali ke login.
    AppConfig.onSessionExpired = () => AppConfig.navigatorKey.currentState?.pushAndRemoveUntil(
        MaterialPageRoute(builder: (_) => const LoginScreen()), (_) => false);
    return MaterialApp(
      navigatorKey: AppConfig.navigatorKey,
      title: 'PKBM Widya Utama',
      debugShowCheckedModeBanner: false,
      theme: buildTheme(),
      home: const SplashScreen(),
    );
  }
}
