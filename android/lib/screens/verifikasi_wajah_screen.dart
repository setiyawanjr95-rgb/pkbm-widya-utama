import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';

import '../core/theme.dart';
import '../data/repository.dart';
import '../models/models.dart';
import '../widgets/common.dart';
import '../widgets/selfie.dart';

/// Daftar wajah acuan untuk absen hadir: persetujuan, selfie, lalu menunggu persetujuan admin.
class VerifikasiWajahScreen extends StatefulWidget {
  const VerifikasiWajahScreen({super.key});

  @override
  State<VerifikasiWajahScreen> createState() => _VerifikasiWajahScreenState();
}

class _VerifikasiWajahScreenState extends State<VerifikasiWajahScreen> {
  late Future<Student> _future = AppConfig.repository.currentStudent();
  PlatformFile? _photo;
  bool _consent = false;
  bool _sending = false;

  Future<void> _take() async {
    try {
      final f = await takeSelfie();
      if (f != null && mounted) setState(() => _photo = f);
    } catch (e) {
      if (mounted) showSnack(context, 'Kamera tidak bisa dibuka: $e');
    }
  }

  Future<void> _send() async {
    setState(() => _sending = true);
    try {
      final s = await AppConfig.repository.enrollFace(_photo!);
      if (!mounted) return;
      setState(() {
        _future = Future.value(s);
        _photo = null;
      });
      showSnack(context, 'Foto wajah terkirim, tunggu persetujuan admin');
    } catch (e) {
      if (mounted) showSnack(context, '$e');
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Verifikasi Wajah')),
      body: Loader<Student>(
        future: _future,
        builder: (s) => ListView(
          padding: const EdgeInsets.all(16),
          children: [
            _StatusCard(student: s),
            const SizedBox(height: 16),
            if (s.faceStatus == 'approved')
              const Text(
                'Wajah kamu sudah terverifikasi. Saat absen hadir, ambil selfie dan sistem mencocokkannya '
                'otomatis. Kalau mau ganti foto, hubungi admin.',
                style: TextStyle(color: AppColors.textMuted, height: 1.5),
              )
            else
              ..._form(s),
          ],
        ),
      ),
    );
  }

  List<Widget> _form(Student s) => [
        Text(s.faceStatus == 'pending' ? 'Ganti foto yang dikirim' : 'Daftarkan wajah',
            style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
        const SizedBox(height: 8),
        const Text(
          'Tips: wajah menghadap kamera, cahaya terang dari depan, tanpa masker/kacamata hitam, '
          'dan hanya kamu di foto.',
          style: TextStyle(color: AppColors.textMuted, fontSize: 13, height: 1.5),
        ),
        const SizedBox(height: 12),
        AspectRatio(
          aspectRatio: 1,
          child: InkWell(
            onTap: _sending ? null : _take,
            borderRadius: BorderRadius.circular(16),
            child: Container(
              decoration: BoxDecoration(
                color: AppColors.primaryLight,
                borderRadius: BorderRadius.circular(16),
                border: Border.all(color: AppColors.border),
              ),
              clipBehavior: Clip.antiAlias,
              child: _photo?.bytes != null
                  ? Image.memory(_photo!.bytes!, fit: BoxFit.cover)
                  : Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        Icon(Icons.face_retouching_natural_rounded, size: 64, color: AppColors.primary),
                        const SizedBox(height: 8),
                        const Text('Ketuk untuk ambil selfie',
                            style: TextStyle(fontWeight: FontWeight.w600)),
                      ],
                    ),
            ),
          ),
        ),
        const SizedBox(height: 12),
        AppCard(
          padding: const EdgeInsets.fromLTRB(4, 4, 12, 4),
          child: CheckboxListTile(
            value: _consent,
            onChanged: _sending ? null : (v) => setState(() => _consent = v ?? false),
            controlAffinity: ListTileControlAffinity.leading,
            contentPadding: EdgeInsets.zero,
            title: const Text(
              'Saya setuju foto wajah saya disimpan dan dipakai PKBM hanya untuk verifikasi absen. '
              'Selfie absen dihapus otomatis setelah 90 hari. Untuk warga belajar di bawah umur, '
              'persetujuan diberikan bersama orang tua/wali.',
              style: TextStyle(fontSize: 12.5, height: 1.45),
            ),
          ),
        ),
        const SizedBox(height: 12),
        Row(
          children: [
            if (_photo != null) ...[
              Expanded(
                child: OutlinedButton.icon(
                  onPressed: _sending ? null : _take,
                  icon: const Icon(Icons.refresh_rounded),
                  label: const Text('Ulangi'),
                ),
              ),
              const SizedBox(width: 10),
            ],
            Expanded(
              child: FilledButton.icon(
                onPressed: _photo == null ? _take : (_consent && !_sending ? _send : null),
                icon: Icon(_photo == null ? Icons.camera_alt_rounded : Icons.send_rounded),
                label: Text(_photo == null ? 'Ambil selfie' : (_sending ? 'Mengirim...' : 'Kirim')),
              ),
            ),
          ],
        ),
      ];
}

class _StatusCard extends StatelessWidget {
  final Student student;

  const _StatusCard({required this.student});

  @override
  Widget build(BuildContext context) {
    final (label, color, icon, text) = switch (student.faceStatus) {
      'approved' => ('Terverifikasi', AppColors.success, Icons.verified_rounded, 'Kamu bisa absen hadir pakai selfie.'),
      'pending' => (
          'Menunggu persetujuan',
          AppColors.warning,
          Icons.hourglass_top_rounded,
          'Admin sedang memeriksa foto kamu. Sementara itu, minta tutor mengisi absen kamu.'
        ),
      'rejected' => (
          'Ditolak',
          AppColors.danger,
          Icons.cancel_rounded,
          'Alasan: ${student.faceNote ?? '-'}. Silakan ambil foto baru di bawah.'
        ),
      _ => (
          'Belum daftar',
          AppColors.textMuted,
          Icons.face_rounded,
          'Absen hadir wajib verifikasi wajah. Daftarkan wajah kamu sekali di sini.'
        ),
    };
    return AppCard(
      child: Row(
        children: [
          Icon(icon, color: color, size: 40),
          const SizedBox(width: 14),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                StatusChip(label: label, color: color),
                const SizedBox(height: 6),
                Text(text, style: const TextStyle(fontSize: 13, height: 1.4)),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
