import 'package:flutter/material.dart';
import 'package:webview_flutter/webview_flutter.dart';

/// Android/iOS: WebView dengan JS channel "PKBM" untuk menerima skor dari halaman pemutar.
class H5pView extends StatefulWidget {
  final String url;
  final void Function(String json) onMessage;

  const H5pView({super.key, required this.url, required this.onMessage});

  @override
  State<H5pView> createState() => _H5pViewState();
}

class _H5pViewState extends State<H5pView> {
  late final WebViewController _controller = WebViewController()
    ..setJavaScriptMode(JavaScriptMode.unrestricted)
    ..setBackgroundColor(Colors.white)
    ..addJavaScriptChannel('PKBM', onMessageReceived: (m) => widget.onMessage(m.message))
    ..loadRequest(Uri.parse(widget.url));

  @override
  Widget build(BuildContext context) => WebViewWidget(controller: _controller);
}
