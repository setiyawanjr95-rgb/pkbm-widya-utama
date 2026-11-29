#!/usr/bin/env python3
"""Pasang tampilan dari panel admin ke source app sebelum build APK / versi web.

Ambil /api/app-config (nama, nama pendek, logo, warna) lalu:
  - nama di bawah ikon Android (AndroidManifest android:label)
  - nama, warna & teks di web/manifest.json dan web/index.html (PWA iPhone/laptop)
  - kalau ada logo: ikon Android + PWA dibuat ulang dari logo (latar putih) pakai
    tool/brand_icon.dart dan flutter_launcher_icons.

Pakai: python3 apply-branding.py <folder app flutter> [url api]
Server tidak bisa dihubungi = tidak ada yang diubah (tetap tampilan bawaan repo), exit 0.
Butuh `flutter`/`dart` di PATH (source /etc/profile.d/flutter.sh dulu).
"""
import colorsys
import html
import json
import re
import subprocess
import sys
import urllib.request
from pathlib import Path

app = Path(sys.argv[1]).resolve()
api = (sys.argv[2] if len(sys.argv) > 2 else 'https://pkbm.netwarga.my.id/api').rstrip('/')
HEX = re.compile(r'^#[0-9a-fA-F]{6}$')


def fetch(url, timeout=20):
    req = urllib.request.Request(url, headers={'Accept': 'application/json', 'User-Agent': 'pkbm-build'})
    with urllib.request.urlopen(req, timeout=timeout) as r:
        return r.read()


def darker(hex_color, amount=0.1):
    r, g, b = (int(hex_color[i:i + 2], 16) / 255 for i in (1, 3, 5))
    h, l, s = colorsys.rgb_to_hls(r, g, b)
    r, g, b = colorsys.hls_to_rgb(h, max(0.0, l - amount), s)
    return '#%02X%02X%02X' % (round(r * 255), round(g * 255), round(b * 255))


def run(*cmd):
    print('+', ' '.join(cmd), flush=True)
    subprocess.run(cmd, cwd=app, check=True, stdin=subprocess.DEVNULL)


try:
    cfg = json.loads(fetch(f'{api}/app-config'))['data']
except Exception as e:  # noqa: BLE001 - server mati / offline: build tetap jalan
    print(f'Peringatan: pengaturan app dari panel tidak bisa diambil ({e}). Pakai tampilan bawaan.')
    sys.exit(0)

name = (cfg.get('name') or 'PKBM').strip()
short = (cfg.get('short_name') or name).strip()
primary = cfg.get('primary_color') if HEX.match(cfg.get('primary_color') or '') else '#0194F3'
dark = darker(primary)
print(f'Branding: nama="{name}", nama pendek="{short}", warna={primary}, logo={cfg.get("logo_url") or "-"}')

# 1) Nama di bawah ikon Android
manifest = app / 'android/app/src/main/AndroidManifest.xml'
text = manifest.read_text()
text = re.sub(r'android:label="[^"]*"', f'android:label="{html.escape(short, quote=True)}"', text, count=1)
manifest.write_text(text)

# 2) PWA: manifest.json
web_manifest = app / 'web/manifest.json'
data = json.loads(web_manifest.read_text())
data.update(name=name, short_name=short, background_color=primary, theme_color=primary,
            description=f'Aplikasi belajar online {name}.')
web_manifest.write_text(json.dumps(data, indent=4, ensure_ascii=False))

# 3) PWA: index.html (judul tab, warna latar saat memuat, nama di layar utama iPhone)
index = app / 'web/index.html'
text = index.read_text()
esc_name, esc_short = html.escape(name), html.escape(short, quote=True)
text = re.sub(r'<title>.*?</title>', f'<title>{esc_name}</title>', text, count=1)
text = re.sub(r'(<meta name="apple-mobile-web-app-title" content=")[^"]*', rf'\g<1>{esc_short}', text)
text = re.sub(r'(<meta name="theme-color" content=")[^"]*', rf'\g<1>{primary}', text)
text = re.sub(r'(<meta name="description" content=")[^"]*',
              rf'\g<1>Aplikasi belajar online {html.escape(name, quote=True)}.', text)
text = re.sub(r'Memuat [^<]*…', f'Memuat {esc_name}…', text)
text = text.replace('#0194F3', primary).replace('#0770CD', dark)
index.write_text(text)

# 4) Ikon dari logo
logo_url = cfg.get('logo_url')
if not logo_url:
    print('Belum ada logo di panel: ikon tetap bawaan.')
    sys.exit(0)

brand = app / 'branding'
brand.mkdir(exist_ok=True)
logo = brand / ('logo' + (Path(logo_url.split('?')[0]).suffix.lower() or '.png'))
try:
    logo.write_bytes(fetch(logo_url, timeout=60))
except Exception as e:  # noqa: BLE001
    print(f'Peringatan: logo tidak bisa diunduh ({e}). Ikon tetap bawaan.')
    sys.exit(0)

(app / 'flutter_launcher_icons.yaml').write_text(f'''flutter_launcher_icons:
  android: true
  ios: false
  image_path: branding/icon.png
  min_sdk_android: 21
  adaptive_icon_background: "#FFFFFF"
  adaptive_icon_foreground: branding/icon.png
  adaptive_icon_foreground_inset: 16
  web:
    generate: true
    image_path: branding/icon.png
    background_color: "{primary}"
    theme_color: "{primary}"
''')
run('flutter', 'pub', 'get')
run('dart', 'run', 'tool/brand_icon.dart', str(logo), 'branding/icon.png', '1024', '0.12')
run('dart', 'run', 'flutter_launcher_icons', '-f', 'flutter_launcher_icons.yaml')
# Ikon layar utama iPhone (180px, tanpa transparan) dan favicon
run('dart', 'run', 'tool/brand_icon.dart', str(logo), 'web/icons/apple-touch-icon.png', '180', '0.12')
run('dart', 'run', 'tool/brand_icon.dart', str(logo), 'web/favicon.png', '64', '0.06')
print('Ikon app dibuat dari logo panel.')
