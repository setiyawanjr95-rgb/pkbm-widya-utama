import 'dart:async';
import 'dart:js_interop';
import 'dart:ui_web' as ui_web;

import 'package:flutter/material.dart';
import 'package:web/web.dart' as web;

/// Versi web (iPhone/laptop): iframe ke halaman pemutar, skor diterima lewat postMessage.
class H5pView extends StatefulWidget {
  final String url;
  final void Function(String json) onMessage;

  const H5pView({super.key, required this.url, required this.onMessage});

  @override
  State<H5pView> createState() => _H5pViewState();
}

class _H5pViewState extends State<H5pView> {
  static int _seq = 0;
  late final String _viewType = 'pkbm-h5p-${_seq++}';
  late final StreamSubscription<web.MessageEvent> _sub;

  @override
  void initState() {
    super.initState();
    ui_web.platformViewRegistry.registerViewFactory(_viewType, (int _) {
      return web.HTMLIFrameElement()
        ..src = widget.url
        ..allow = 'fullscreen'
        ..style.border = 'none'
        ..style.width = '100%'
        ..style.height = '100%';
    });
    final origin = Uri.parse(widget.url).origin;
    _sub = web.window.onMessage.listen((e) {
      final data = e.data;
      // Hanya terima pesan dari server pemutar H5P
      if (e.origin == origin && data != null && data.isA<JSString>()) {
        widget.onMessage((data as JSString).toDart);
      }
    });
  }

  @override
  void dispose() {
    _sub.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => HtmlElementView(viewType: _viewType);
}
