import 'package:flutter/material.dart';

class AppColors {
  static const defaultPrimary = Color(0xFF0194F3);
  static const defaultAccent = Color(0xFFFF5E1F);

  // Warna utama & tombol aksi bisa diganti admin dari panel (lihat Branding),
  // varian gelap/terang dihitung otomatis dari warna utama.
  static Color primary = defaultPrimary;
  static Color primaryDark = const Color(0xFF0770CD);
  static Color primaryDeep = const Color(0xFF0A4A87);
  static Color primaryLight = const Color(0xFFE8F5FE);
  static Color accent = defaultAccent;

  static void applyBrand({required Color primary, required Color accent}) {
    AppColors.accent = accent;
    if (primary == AppColors.primary) return;
    AppColors.primary = primary;
    final hsl = HSLColor.fromColor(primary);
    primaryDark = hsl.withLightness((hsl.lightness - 0.1).clamp(0.0, 1.0)).toColor();
    primaryDeep = hsl.withLightness((hsl.lightness - 0.22).clamp(0.0, 1.0)).toColor();
    primaryLight = Color.lerp(Colors.white, primary, 0.09)!;
  }

  static const background = Color(0xFFF7F9FA);
  static const text = Color(0xFF03121A);
  static const textMuted = Color(0xFF687176);
  static const border = Color(0xFFE6EAED);
  static const success = Color(0xFF22A55B);
  static const warning = Color(0xFFF5A524);
  static const danger = Color(0xFFE5484D);
  static const purple = Color(0xFF7B5CF5);
  static const gold = Color(0xFFFFB400);
}

ThemeData buildTheme() {
  final base = ThemeData(
    useMaterial3: true,
    colorScheme: ColorScheme.fromSeed(
      seedColor: AppColors.primary,
      primary: AppColors.primary,
      surface: Colors.white,
    ),
    scaffoldBackgroundColor: AppColors.background,
  );
  return base.copyWith(
    appBarTheme: AppBarTheme(
      backgroundColor: AppColors.primary,
      foregroundColor: Colors.white,
      elevation: 0,
      scrolledUnderElevation: 0,
      centerTitle: false,
      titleTextStyle: const TextStyle(
        color: Colors.white,
        fontSize: 18,
        fontWeight: FontWeight.w700,
      ),
    ),
    elevatedButtonTheme: ElevatedButtonThemeData(
      style: ElevatedButton.styleFrom(
        // Tombol aksi utama oranye seperti tombol "Cari" di Traveloka
        backgroundColor: AppColors.accent,
        foregroundColor: Colors.white,
        minimumSize: const Size.fromHeight(50),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
        textStyle: const TextStyle(fontSize: 15, fontWeight: FontWeight.w700),
      ),
    ),
    outlinedButtonTheme: OutlinedButtonThemeData(
      style: OutlinedButton.styleFrom(
        foregroundColor: AppColors.primary,
        minimumSize: const Size.fromHeight(50),
        side: BorderSide(color: AppColors.primary, width: 1.4),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
        textStyle: const TextStyle(fontSize: 15, fontWeight: FontWeight.w700),
      ),
    ),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: Colors.white,
      contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 16),
      border: OutlineInputBorder(
        borderRadius: BorderRadius.circular(12),
        borderSide: const BorderSide(color: AppColors.border),
      ),
      enabledBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(12),
        borderSide: const BorderSide(color: AppColors.border),
      ),
      focusedBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(12),
        borderSide: BorderSide(color: AppColors.primary, width: 1.5),
      ),
    ),
  );
}
