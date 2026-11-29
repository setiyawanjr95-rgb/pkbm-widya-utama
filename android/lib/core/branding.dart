import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';

import 'theme.dart';

/// Tampilan app yang diatur admin di panel web (Pengaturan Website > Identitas/Kontak/Aplikasi):
/// nama, slogan, logo, warna, dan kontak bantuan. Disimpan di perangkat supaya langsung
/// terpakai saat app dibuka (juga offline), lalu diperbarui dari server di layar splash.
class Branding extends ChangeNotifier {
  Branding._();

  static final instance = Branding._();

  static const _prefsKey = 'app_config';

  String name = 'PKBM Widya Utama';
  String tagline = 'Belajar Tanpa Batas, Raih Masa Depan';
  String? logoUrl;
  String? whatsappUrl;
  String phone = '';
  String email = '';
  String websiteUrl = '';

  static Color? _parseColor(dynamic v) {
    final hex = '${v ?? ''}'.replaceFirst('#', '');
    if (hex.length != 6) return null;
    final n = int.tryParse(hex, radix: 16);
    return n == null ? null : Color(0xFF000000 | n);
  }

  void _apply(Map<String, dynamic> j) {
    String str(String k, String fallback) {
      final v = '${j[k] ?? ''}'.trim();
      return v.isEmpty ? fallback : v;
    }

    name = str('name', name);
    tagline = '${j['tagline'] ?? tagline}';
    logoUrl = (j['logo_url'] as String?)?.isNotEmpty == true ? j['logo_url'] : null;
    whatsappUrl = (j['whatsapp_url'] as String?)?.isNotEmpty == true ? j['whatsapp_url'] : null;
    phone = '${j['phone'] ?? ''}';
    email = '${j['email'] ?? ''}';
    websiteUrl = '${j['website_url'] ?? ''}';
    AppColors.applyBrand(
      primary: _parseColor(j['primary_color']) ?? AppColors.defaultPrimary,
      accent: _parseColor(j['accent_color']) ?? AppColors.defaultAccent,
    );
  }

  /// Pakai pengaturan terakhir yang tersimpan di perangkat (dipanggil sebelum runApp).
  Future<void> loadCached() async {
    final raw = (await SharedPreferences.getInstance()).getString(_prefsKey);
    if (raw == null) return;
    try {
      _apply(jsonDecode(raw) as Map<String, dynamic>);
    } catch (_) {
      // cache rusak, abaikan
    }
  }

  /// Ambil pengaturan terbaru dari server. Gagal (offline) tidak apa-apa, tetap pakai cache.
  Future<void> refresh(String apiBaseUrl) async {
    try {
      final res = await http
          .get(Uri.parse('$apiBaseUrl/app-config'), headers: {'Accept': 'application/json'})
          .timeout(const Duration(seconds: 6));
      if (res.statusCode != 200) return;
      final data = jsonDecode(res.body)['data'] as Map<String, dynamic>;
      _apply(data);
      await (await SharedPreferences.getInstance()).setString(_prefsKey, jsonEncode(data));
      notifyListeners();
    } catch (_) {
      // offline / server tidak bisa dihubungi
    }
  }
}
