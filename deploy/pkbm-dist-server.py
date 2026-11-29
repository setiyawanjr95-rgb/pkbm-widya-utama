#!/usr/bin/env python3
"""Server unduhan APK + aplikasi web PKBM (port 8080), dipakai lewat Cloudflare tunnel.

Beda dengan `python3 -m http.server`:
- .wasm dikirim sebagai application/wasm (wajib untuk CanvasKit Flutter web)
- semua file diberi Cache-Control: no-cache, supaya Cloudflare/browser tidak
  menyimpan versi lama setelah update (tetap hemat: browser dapat 304 kalau tidak berubah)
"""
import functools
import http.server
import mimetypes
import sys

mimetypes.add_type('application/wasm', '.wasm')
mimetypes.add_type('application/manifest+json', '.webmanifest')
mimetypes.add_type('application/vnd.android.package-archive', '.apk')


class Handler(http.server.SimpleHTTPRequestHandler):
    def end_headers(self):
        self.send_header('Cache-Control', 'no-cache')
        super().end_headers()


if __name__ == '__main__':
    directory = sys.argv[1] if len(sys.argv) > 1 else '/opt/pkbm/dist'
    port = int(sys.argv[2]) if len(sys.argv) > 2 else 8080
    server = http.server.ThreadingHTTPServer(('', port), functools.partial(Handler, directory=directory))
    server.serve_forever()
