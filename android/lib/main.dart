import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import 'core/branding.dart';
import 'core/theme.dart';
import 'data/repository.dart';
import 'screens/login_screen.dart';
import 'screens/splash_screen.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  SystemChrome.setPreferredOrientations([DeviceOrientation.portraitUp]);
  // Nama, logo & warna terakhir dari panel admin, supaya tampilan benar sejak layar pertama
  await Branding.instance.loadCached();
  runApp(const PkbmApp());
}

class PkbmApp extends StatelessWidget {
  const PkbmApp({super.key});

  @override
  Widget build(BuildContext context) {
    // Token ditolak server (401): tutup semua layar dan kembali ke login.
    AppConfig.onSessionExpired = () => AppConfig.navigatorKey.currentState?.pushAndRemoveUntil(
        MaterialPageRoute(builder: (_) => const LoginScreen()), (_) => false);
    // Dibangun ulang kalau pengaturan tampilan dari server berubah (warna, nama)
    return ListenableBuilder(
      listenable: Branding.instance,
      builder: (context, _) => MaterialApp(
        navigatorKey: AppConfig.navigatorKey,
        title: Branding.instance.name,
        debugShowCheckedModeBanner: false,
        theme: buildTheme(),
        // Jam selalu format 24 jam (termasuk pemilih jam), apa pun setelan HP.
        builder: (context, child) => MediaQuery(
          data: MediaQuery.of(context).copyWith(alwaysUse24HourFormat: true),
          child: child!,
        ),
        home: const SplashScreen(),
      ),
    );
  }
}
