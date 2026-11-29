import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../core/branding.dart';
import '../core/theme.dart';

/// Logo lembaga. Pakai logo yang diunggah admin di panel (Pengaturan Website > Identitas)
/// kalau ada; kalau belum ada / gagal dimuat, pakai gambar bawaan (buku terbuka + figur pelajar).
/// Logo unggahan selalu ditaruh di kotak putih supaya tetap jelas di atas latar berwarna.
class PkbmLogo extends StatelessWidget {
  final double size;
  final Color? color; // warna gambar bawaan, default warna utama
  final Color accent;

  const PkbmLogo({super.key, this.size = 88, this.color, this.accent = AppColors.gold});

  @override
  Widget build(BuildContext context) {
    // dengarkan Branding: logo baru dari server langsung tampil walau widget ini const
    return ListenableBuilder(listenable: Branding.instance, builder: (context, _) => _logo());
  }

  Widget _logo() {
    final url = Branding.instance.logoUrl;
    if (url == null) return _DefaultLogo(size: size, color: color ?? AppColors.primary, accent: accent);
    return Container(
      width: size,
      height: size,
      padding: EdgeInsets.all(size * 0.1),
      decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(size * 0.24)),
      child: Image.network(
        url,
        fit: BoxFit.contain,
        // versi web: pakai <img> biasa supaya gambar dari domain lain (tanpa CORS) tetap tampil
        webHtmlElementStrategy: WebHtmlElementStrategy.prefer,
        errorBuilder: (_, __, ___) =>
            _DefaultLogo(size: size * 0.8, color: AppColors.primary, accent: accent),
      ),
    );
  }
}

class _DefaultLogo extends StatelessWidget {
  final double size;
  final Color color;
  final Color accent;

  const _DefaultLogo({required this.size, required this.color, required this.accent});

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: size,
      height: size,
      child: Stack(
        alignment: Alignment.center,
        children: [
          Positioned(
            top: 0,
            child: Icon(Icons.circle, size: size * 0.24, color: color),
          ),
          Positioned(
            bottom: 0,
            child: Icon(Icons.auto_stories_rounded, size: size * 0.78, color: color),
          ),
          Positioned(
            top: size * 0.2,
            child: Icon(Icons.keyboard_arrow_up_rounded, size: size * 0.42, color: accent),
          ),
        ],
      ),
    );
  }
}

class AppCard extends StatelessWidget {
  final Widget child;
  final EdgeInsetsGeometry padding;
  final VoidCallback? onTap;
  final Color? color;

  const AppCard({
    super.key,
    required this.child,
    this.padding = const EdgeInsets.all(16),
    this.onTap,
    this.color,
  });

  @override
  Widget build(BuildContext context) {
    // Bayangan di luar Material agar tidak menggelapkan isi kartu
    return DecoratedBox(
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(16),
        boxShadow: const [
          BoxShadow(color: Color(0x0F03121A), blurRadius: 8, offset: Offset(0, 2)),
        ],
      ),
      child: Material(
        color: color ?? Colors.white,
        borderRadius: BorderRadius.circular(16),
        child: InkWell(
          borderRadius: BorderRadius.circular(16),
          onTap: onTap,
          child: Container(
            padding: padding,
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(16),
              border: Border.all(color: AppColors.border.withValues(alpha: 0.7)),
            ),
            child: child,
          ),
        ),
      ),
    );
  }
}

class IconBadge extends StatelessWidget {
  final IconData icon;
  final Color color;
  final double size;

  const IconBadge({super.key, required this.icon, required this.color, this.size = 44});

  @override
  Widget build(BuildContext context) {
    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.12),
        borderRadius: BorderRadius.circular(12),
      ),
      child: Icon(icon, color: color, size: size * 0.55),
    );
  }
}

class ProgressBar extends StatelessWidget {
  final double value;
  final Color? color;
  final Color? background;
  final double height;

  const ProgressBar({
    super.key,
    required this.value,
    this.color,
    this.background,
    this.height = 6,
  });

  @override
  Widget build(BuildContext context) {
    return ClipRRect(
      borderRadius: BorderRadius.circular(height),
      child: LinearProgressIndicator(
        value: value,
        minHeight: height,
        color: color ?? AppColors.primary,
        backgroundColor: background ?? AppColors.primaryLight,
      ),
    );
  }
}

class SectionHeader extends StatelessWidget {
  final String title;
  final VoidCallback? onSeeAll;

  const SectionHeader({super.key, required this.title, this.onSeeAll});

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        Expanded(
          child: Text(title,
              style: const TextStyle(
                  fontSize: 15, fontWeight: FontWeight.w700, color: AppColors.text)),
        ),
        if (onSeeAll != null)
          TextButton(
            onPressed: onSeeAll,
            child: const Text('Lihat semua',
                style: TextStyle(fontWeight: FontWeight.w600, fontSize: 13)),
          ),
      ],
    );
  }
}

class SegmentTabs extends StatelessWidget {
  final List<String> tabs;
  final int index;
  final ValueChanged<int> onChanged;

  const SegmentTabs({super.key, required this.tabs, required this.index, required this.onChanged});

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(4),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: AppColors.border),
      ),
      child: Row(
        children: [
          for (var i = 0; i < tabs.length; i++)
            Expanded(
              child: GestureDetector(
                onTap: () => onChanged(i),
                child: AnimatedContainer(
                  duration: const Duration(milliseconds: 200),
                  padding: const EdgeInsets.symmetric(vertical: 10),
                  decoration: BoxDecoration(
                    color: i == index ? AppColors.primary : Colors.transparent,
                    borderRadius: BorderRadius.circular(9),
                  ),
                  alignment: Alignment.center,
                  child: Text(
                    tabs[i],
                    style: TextStyle(
                      fontWeight: FontWeight.w600,
                      fontSize: 13,
                      color: i == index ? Colors.white : AppColors.textMuted,
                    ),
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }
}

class StatusChip extends StatelessWidget {
  final String label;
  final Color color;
  final IconData? icon;

  const StatusChip({super.key, required this.label, required this.color, this.icon});

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.12),
        borderRadius: BorderRadius.circular(20),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          if (icon != null) ...[
            Icon(icon, size: 13, color: color),
            const SizedBox(width: 4),
          ],
          Text(label,
              style: TextStyle(color: color, fontSize: 11.5, fontWeight: FontWeight.w600)),
        ],
      ),
    );
  }
}

class FileTile extends StatelessWidget {
  final String name;
  final String size;
  final VoidCallback? onTap;
  final Widget? trailing;

  const FileTile({super.key, required this.name, required this.size, this.onTap, this.trailing});

  @override
  Widget build(BuildContext context) {
    final ext = name.split('.').last.toUpperCase();
    final color = ext == 'PDF'
        ? AppColors.danger
        : (ext == 'JPG' || ext == 'PNG' ? AppColors.success : AppColors.primary);
    return AppCard(
      padding: const EdgeInsets.all(12),
      onTap: onTap,
      child: Row(
        children: [
          Container(
            width: 40,
            height: 40,
            decoration: BoxDecoration(color: color, borderRadius: BorderRadius.circular(8)),
            alignment: Alignment.center,
            child: Text(ext.length > 4 ? ext.substring(0, 4) : ext,
                style: const TextStyle(
                    color: Colors.white, fontSize: 10, fontWeight: FontWeight.w800)),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(name,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13.5)),
                const SizedBox(height: 2),
                Text(size, style: const TextStyle(color: AppColors.textMuted, fontSize: 12)),
              ],
            ),
          ),
          trailing ?? const Icon(Icons.chevron_right_rounded, color: AppColors.textMuted),
        ],
      ),
    );
  }
}

/// FutureBuilder dengan loading & error standar.
class Loader<T> extends StatelessWidget {
  final Future<T> future;
  final Widget Function(T data) builder;

  const Loader({super.key, required this.future, required this.builder});

  @override
  Widget build(BuildContext context) {
    return FutureBuilder<T>(
      future: future,
      builder: (context, snap) {
        if (snap.hasError) {
          return Center(
            child: Padding(
              padding: const EdgeInsets.all(24),
              child: Text('${snap.error}', textAlign: TextAlign.center),
            ),
          );
        }
        if (!snap.hasData) return const Center(child: CircularProgressIndicator());
        return builder(snap.data as T);
      },
    );
  }
}

void showSnack(BuildContext context, String msg) {
  ScaffoldMessenger.of(context)
    ..hideCurrentSnackBar()
    ..showSnackBar(SnackBar(content: Text(msg), behavior: SnackBarBehavior.floating));
}

/// Tombol bantuan / lupa password: buka WhatsApp admin (atau telepon / email) dari kontak
/// yang diisi di panel. [message] jadi teks awal chat WhatsApp.
Future<void> contactAdmin(BuildContext context, [String message = '']) async {
  final b = Branding.instance;
  final phone = b.phone.replaceAll(RegExp(r'[^0-9+]'), '');
  final url = b.whatsappUrl != null
      ? (message.isEmpty ? b.whatsappUrl : '${b.whatsappUrl}?text=${Uri.encodeComponent(message)}')
      : phone.isNotEmpty
          ? 'tel:$phone'
          : (b.email.isNotEmpty ? 'mailto:${b.email}' : null);
  if (url == null) return showSnack(context, 'Hubungi admin ${b.name}');
  await openLink(context, url);
}

/// Buka link file/video di aplikasi lain (browser, YouTube, pembaca PDF).
Future<void> openLink(BuildContext context, String? url) async {
  final uri = url == null ? null : Uri.tryParse(url);
  if (uri == null || !await launchUrl(uri, mode: LaunchMode.externalApplication)) {
    if (context.mounted) showSnack(context, 'File belum tersedia');
  }
}
