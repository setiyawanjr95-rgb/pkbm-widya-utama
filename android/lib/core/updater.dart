import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:ota_update/ota_update.dart';

import '../data/repository.dart';
import '../widgets/common.dart';
import 'build_info.dart';
import 'theme.dart';

/// Info build APK terbaru dari server (version.json, dibuat update-apk.sh).
class UpdateInfo {
  final int build;
  final String version;
  final String apkUrl;
  final String? sha256;

  const UpdateInfo({required this.build, required this.version, required this.apkUrl, this.sha256});
}

/// Update APK dari dalam app: cek version.json, unduh APK baru, lalu buka layar instal Android.
/// Hanya untuk APK Android (versi web/PWA selalu otomatis terbaru).
class AppUpdater {
  static const versionUrl = String.fromEnvironment('UPDATE_URL',
      defaultValue: 'https://apk-pkbm.netwarga.my.id/version.json');

  static bool get supported => !kIsWeb && defaultTargetPlatform == TargetPlatform.android;

  /// null = tidak ada versi baru, gagal cek, atau bukan APK Android.
  static Future<UpdateInfo?> fetch({bool includeDev = false}) async {
    if (!supported || (appBuild == 0 && !includeDev)) return null;
    try {
      final res = await http.get(Uri.parse(versionUrl)).timeout(const Duration(seconds: 8));
      if (res.statusCode != 200) return null;
      final j = jsonDecode(res.body) as Map<String, dynamic>;
      final build = (j['build'] as num?)?.toInt() ?? 0;
      if (build <= appBuild || j['apk'] == null) return null;
      return UpdateInfo(
        build: build,
        version: '${j['version'] ?? build}',
        apkUrl: Uri.parse(versionUrl).resolve('${j['apk']}').toString(),
        sha256: j['sha256'],
      );
    } catch (_) {
      return null;
    }
  }

  /// Dipanggil saat app dibuka: kalau ada versi baru, tampilkan tawaran update.
  static void checkOnStartup() {
    fetch().then((info) {
      final ctx = AppConfig.navigatorKey.currentContext;
      if (info != null && ctx != null && ctx.mounted) show(ctx, info);
    });
  }

  /// Dari menu "Cek pembaruan": selalu kasih kabar, ada update atau tidak.
  static Future<void> checkManually(BuildContext context) async {
    if (!supported) {
      showSnack(context, 'Versi web selalu otomatis terbaru');
      return;
    }
    showSnack(context, 'Mengecek pembaruan...');
    final info = await fetch(includeDev: true);
    if (!context.mounted) return;
    if (info == null) {
      showSnack(context, 'Aplikasi sudah versi terbaru');
    } else {
      show(context, info);
    }
  }

  static Future<void> show(BuildContext context, UpdateInfo info) => showDialog(
        context: context,
        barrierDismissible: false,
        builder: (_) => _UpdateDialog(info: info),
      );
}

class _UpdateDialog extends StatefulWidget {
  final UpdateInfo info;

  const _UpdateDialog({required this.info});

  @override
  State<_UpdateDialog> createState() => _UpdateDialogState();
}

class _UpdateDialogState extends State<_UpdateDialog> {
  StreamSubscription<OtaEvent>? _sub;
  bool _busy = false;
  double? _progress;
  String? _message;
  bool _failed = false;

  void _start() {
    setState(() {
      _busy = true;
      _failed = false;
      _progress = 0;
      _message = 'Mengunduh pembaruan...';
    });
    try {
      _sub = OtaUpdate()
          .execute(widget.info.apkUrl,
              destinationFilename: 'pkbm-update.apk', sha256checksum: widget.info.sha256)
          .listen(_onEvent, onError: (Object e) => _fail('$e'));
    } catch (e) {
      _fail('$e');
    }
  }

  void _onEvent(OtaEvent e) {
    if (!mounted) return;
    switch (e.status) {
      case OtaStatus.DOWNLOADING:
        setState(() => _progress = (double.tryParse(e.value ?? '') ?? 0) / 100);
      case OtaStatus.INSTALLING:
      case OtaStatus.INSTALLATION_DONE:
        setState(() {
          _progress = 1;
          _busy = false;
          _message = 'Unduhan selesai. Tekan "Instal" / "Perbarui" di layar berikutnya.';
        });
      case OtaStatus.PERMISSION_NOT_GRANTED_ERROR:
        _fail('Izinkan aplikasi ini memasang pembaruan (Setelan > Instal aplikasi tidak dikenal), lalu coba lagi.');
      case OtaStatus.ALREADY_RUNNING_ERROR:
        setState(() => _message = 'Pembaruan sedang diunduh...');
      default:
        _fail(e.value ?? 'Gagal memasang pembaruan');
    }
  }

  void _fail(String msg) {
    if (!mounted) return;
    setState(() {
      _busy = false;
      _failed = true;
      _message = msg;
    });
  }

  @override
  void dispose() {
    _sub?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      icon: Icon(Icons.system_update_rounded, color: AppColors.primary, size: 36),
      title: const Text('Pembaruan tersedia'),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text('Versi ${widget.info.version} sudah ada. Data dan login kamu tetap aman.',
              style: const TextStyle(height: 1.4)),
          if (_message != null) ...[
            const SizedBox(height: 12),
            Text(_message!,
                style: TextStyle(
                    fontSize: 13, color: _failed ? AppColors.danger : AppColors.textMuted, height: 1.4)),
          ],
          if (_busy) ...[
            const SizedBox(height: 10),
            LinearProgressIndicator(value: _progress == 0 ? null : _progress),
            const SizedBox(height: 4),
            Text('${((_progress ?? 0) * 100).round()}%',
                style: const TextStyle(fontSize: 12, color: AppColors.textMuted)),
          ],
        ],
      ),
      actions: [
        if (_failed)
          TextButton(
            onPressed: () => openLink(context, widget.info.apkUrl),
            child: const Text('Unduh lewat browser'),
          ),
        if (!_busy)
          TextButton(onPressed: () => Navigator.pop(context), child: const Text('Nanti')),
        if (!_busy)
          FilledButton(
            onPressed: _start,
            child: Text(_failed ? 'Coba lagi' : (_progress == 1 ? 'Instal ulang' : 'Perbarui sekarang')),
          ),
      ],
    );
  }
}
