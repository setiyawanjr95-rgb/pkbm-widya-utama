import 'package:file_picker/file_picker.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';

import '../../core/format.dart';
import '../../core/theme.dart';
import '../../data/repository.dart';
import '../../models/tutor_models.dart';
import '../../widgets/common.dart';

const _docExtensions = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx'];

/// Pilih file dari HP. [extensions] null = semua jenis (dicek manual, misalnya .h5p
/// yang tidak dikenal pemilih file Android). [maxMb] batas ukuran di server.
Future<PlatformFile?> pickFile(BuildContext context,
    {List<String>? extensions, List<String>? checkExtensions, required int maxMb}) async {
  final res = await FilePicker.platform.pickFiles(
    type: extensions == null ? FileType.any : FileType.custom,
    allowedExtensions: extensions,
    withData: kIsWeb, // di web file dibaca langsung, tidak ada path
  );
  final f = res?.files.single;
  if (f == null || !context.mounted) return null;
  final ext = f.name.split('.').last.toLowerCase();
  if (checkExtensions != null && !checkExtensions.contains(ext)) {
    showSnack(context, 'Pilih file ${checkExtensions.map((e) => '.$e').join(' / ')}');
    return null;
  }
  if (f.size > maxMb * 1024 * 1024) {
    showSnack(context, 'File terlalu besar, maksimal $maxMb MB');
    return null;
  }
  return f;
}

String _size(int bytes) => bytes >= 1024 * 1024
    ? '${(bytes / 1024 / 1024).toStringAsFixed(1)} MB'
    : '${(bytes / 1024).ceil()} KB';

Future<bool> confirmDelete(BuildContext context, String what) async =>
    await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: Text('Hapus $what?'),
        content: const Text('Data yang dihapus tidak bisa dikembalikan.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Batal')),
          TextButton(
            onPressed: () => Navigator.pop(c, true),
            child: const Text('Hapus', style: TextStyle(color: AppColors.danger)),
          ),
        ],
      ),
    ) ==
    true;

Widget _label(String text) => Padding(
      padding: const EdgeInsets.only(bottom: 6, top: 14),
      child: Text(text, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13.5)),
    );

/// Tambah / ubah materi. Kembali dengan `true` kalau ada perubahan.
class MateriFormScreen extends StatefulWidget {
  final TutorCourse course;
  final TutorMaterial? material;

  const MateriFormScreen({super.key, required this.course, this.material});

  @override
  State<MateriFormScreen> createState() => _MateriFormScreenState();
}

class _MateriFormScreenState extends State<MateriFormScreen> {
  static const _types = {'pdf': 'Dokumen', 'video': 'Video', 'h5p': 'Interaktif'};

  late final m = widget.material;
  late String _type = m?.type ?? 'pdf';
  late final _title = TextEditingController(text: m?.title);
  late final _desc = TextEditingController(text: m?.description);
  late final _url = TextEditingController(text: m?.url);
  late final _duration = TextEditingController(text: m?.durationMinutes?.toString());
  PlatformFile? _file;
  PlatformFile? _h5p;
  bool _saving = false;

  bool get _isQuiz => _type == 'quiz';

  Future<void> _save() async {
    if (_title.text.trim().isEmpty) return showSnack(context, 'Judul wajib diisi');
    if (_type == 'video' && _url.text.trim().isEmpty) return showSnack(context, 'Isi link video');
    if (_type == 'h5p' && _h5p == null && m?.h5pUrl == null) {
      return showSnack(context, 'Pilih file .h5p');
    }
    setState(() => _saving = true);
    try {
      await AppConfig.tutor.saveMaterial(
        courseId: widget.course.id,
        materialId: m?.id,
        title: _title.text.trim(),
        type: _type,
        description: _desc.text.trim(),
        url: _type == 'video' ? _url.text.trim() : null,
        durationMinutes: _type == 'video' ? int.tryParse(_duration.text.trim()) : null,
        file: _type == 'pdf' ? _file : null,
        h5p: _type == 'h5p' ? _h5p : null,
      );
      if (!mounted) return;
      showSnack(context, m == null ? 'Materi ditambahkan, siswa dapat notifikasi' : 'Materi disimpan');
      Navigator.of(context).pop(true);
    } catch (e) {
      if (mounted) showSnack(context, '$e');
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  Future<void> _delete() async {
    if (!await confirmDelete(context, 'materi') || !mounted) return;
    try {
      await AppConfig.tutor.deleteMaterial(m!.id);
      if (mounted) Navigator.of(context).pop(true);
    } catch (e) {
      if (mounted) showSnack(context, '$e');
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(m == null ? 'Tambah Materi' : 'Ubah Materi'),
        actions: [
          if (m != null)
            IconButton(tooltip: 'Hapus', onPressed: _delete, icon: const Icon(Icons.delete_outline_rounded)),
        ],
      ),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
        children: [
          _label('Jenis materi'),
          if (_isQuiz)
            const AppCard(
              color: AppColors.primaryLight,
              child: Text('Ini materi kuis. Soal-soalnya diubah lewat panel admin di website, '
                  'di sini hanya judul & deskripsi.'),
            )
          else
            Wrap(
              spacing: 8,
              children: [
                for (final e in _types.entries)
                  ChoiceChip(
                    label: Text(e.value),
                    selected: _type == e.key,
                    onSelected: (_) => setState(() => _type = e.key),
                  ),
              ],
            ),
          _label('Judul'),
          TextField(controller: _title, decoration: const InputDecoration(hintText: 'Contoh: Bab 2 – Fungsi')),
          _label('Deskripsi (opsional)'),
          TextField(
            controller: _desc,
            minLines: 3,
            maxLines: 6,
            decoration: const InputDecoration(hintText: 'Ringkasan isi materi'),
          ),
          if (_type == 'video') ...[
            _label('Link video (YouTube / Google Drive)'),
            TextField(
              controller: _url,
              keyboardType: TextInputType.url,
              decoration: const InputDecoration(hintText: 'https://youtu.be/...'),
            ),
            _label('Durasi (menit, opsional)'),
            TextField(controller: _duration, keyboardType: TextInputType.number),
          ],
          if (_type == 'pdf') ...[
            _label('File (PDF, Word, PowerPoint, Excel, gambar · maks 50 MB)'),
            _filePicker(
              chosen: _file,
              existing: m?.attachmentName,
              existingSize: m?.attachmentSize,
              onPick: () async {
                final f = await pickFile(context, extensions: _docExtensions, maxMb: 50);
                if (f != null) setState(() => _file = f);
              },
            ),
          ],
          if (_type == 'h5p') ...[
            _label('Paket .h5p (maks 64 MB)'),
            const Text('Buat konten di aplikasi Lumi atau h5p.org lalu ekspor jadi file .h5p. '
                'Skornya otomatis masuk nilai Kuis.',
                style: TextStyle(color: AppColors.textMuted, fontSize: 12.5)),
            const SizedBox(height: 8),
            _filePicker(
              chosen: _h5p,
              existing: m?.h5pUrl != null ? 'Konten H5P terpasang' : null,
              onPick: () async {
                final f = await pickFile(context, checkExtensions: ['h5p', 'zip'], maxMb: 64);
                if (f != null) setState(() => _h5p = f);
              },
            ),
          ],
          const SizedBox(height: 28),
          ElevatedButton(
            onPressed: _saving ? null : _save,
            child: Text(_saving ? 'Mengunggah...' : 'Simpan'),
          ),
        ],
      ),
    );
  }
}

Widget _filePicker({
  required PlatformFile? chosen,
  String? existing,
  String? existingSize,
  required VoidCallback onPick,
}) {
  if (chosen != null) {
    return FileTile(
      name: chosen.name,
      size: _size(chosen.size),
      onTap: onPick,
      trailing: const Icon(Icons.swap_horiz_rounded, color: AppColors.primary),
    );
  }
  if (existing != null) {
    return FileTile(
      name: existing,
      size: existingSize ?? 'Ketuk untuk ganti file',
      onTap: onPick,
      trailing: const Icon(Icons.swap_horiz_rounded, color: AppColors.primary),
    );
  }
  return OutlinedButton.icon(
    onPressed: onPick,
    icon: const Icon(Icons.upload_file_rounded),
    label: const Text('Pilih file'),
  );
}

/// Buat / ubah tugas. Kembali dengan [TutorAssignment] hasil simpan, atau `true` kalau dihapus
/// (sekalian menutup layar kiriman tugas yang membukanya).
class TugasFormScreen extends StatefulWidget {
  final TutorCourse course;
  final TutorAssignment? assignment;

  const TugasFormScreen({super.key, required this.course, this.assignment});

  @override
  State<TugasFormScreen> createState() => _TugasFormScreenState();
}

class _TugasFormScreenState extends State<TugasFormScreen> {
  late final a = widget.assignment;
  late final _title = TextEditingController(text: a?.title);
  late final _instruction = TextEditingController(text: a?.instruction);
  late DateTime _deadline = a?.deadline ??
      DateTime.now().add(const Duration(days: 7)).copyWith(hour: 23, minute: 59, second: 0, millisecond: 0, microsecond: 0);
  PlatformFile? _file;
  bool _saving = false;

  Future<void> _pickDeadline() async {
    final date = await showDatePicker(
      context: context,
      initialDate: _deadline,
      firstDate: DateTime.now().subtract(const Duration(days: 365)),
      lastDate: DateTime.now().add(const Duration(days: 365 * 2)),
    );
    if (date == null || !mounted) return;
    final time = await showTimePicker(context: context, initialTime: TimeOfDay.fromDateTime(_deadline));
    if (!mounted) return;
    setState(() => _deadline = DateTime(date.year, date.month, date.day,
        time?.hour ?? _deadline.hour, time?.minute ?? _deadline.minute));
  }

  Future<void> _save() async {
    if (_title.text.trim().isEmpty) return showSnack(context, 'Judul tugas wajib diisi');
    setState(() => _saving = true);
    try {
      final saved = await AppConfig.tutor.saveAssignment(
        courseId: widget.course.id,
        assignmentId: a?.id,
        title: _title.text.trim(),
        instruction: _instruction.text.trim(),
        deadline: _deadline,
        file: _file,
      );
      if (!mounted) return;
      showSnack(context, a == null ? 'Tugas dibuat, siswa dapat notifikasi' : 'Tugas disimpan');
      Navigator.of(context).pop(saved);
    } catch (e) {
      if (mounted) showSnack(context, '$e');
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  Future<void> _delete() async {
    if (!await confirmDelete(context, 'tugas beserta semua kiriman siswa') || !mounted) return;
    try {
      await AppConfig.tutor.deleteAssignment(a!.id);
      if (!mounted) return;
      // tutup form dan layar daftar kiriman tugas ini
      Navigator.of(context)
        ..pop(true)
        ..pop(true);
    } catch (e) {
      if (mounted) showSnack(context, '$e');
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(a == null ? 'Buat Tugas' : 'Ubah Tugas'),
        actions: [
          if (a != null)
            IconButton(tooltip: 'Hapus', onPressed: _delete, icon: const Icon(Icons.delete_outline_rounded)),
        ],
      ),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
        children: [
          _label('Judul tugas'),
          TextField(controller: _title, decoration: const InputDecoration(hintText: 'Contoh: Latihan Bab 2')),
          _label('Instruksi'),
          TextField(
            controller: _instruction,
            minLines: 4,
            maxLines: 10,
            decoration: const InputDecoration(hintText: 'Jelaskan apa yang harus dikerjakan & dikumpulkan'),
          ),
          _label('Batas pengumpulan'),
          AppCard(
            onTap: _pickDeadline,
            child: Row(
              children: [
                const Icon(Icons.event_rounded, color: AppColors.primary),
                const SizedBox(width: 12),
                Expanded(
                  child: Text('${dayShort(_deadline)}, ${dateTime(_deadline)}',
                      style: const TextStyle(fontWeight: FontWeight.w700)),
                ),
                const Text('Ubah', style: TextStyle(color: AppColors.primary, fontWeight: FontWeight.w600)),
              ],
            ),
          ),
          _label('Lampiran soal (opsional · maks 50 MB)'),
          _filePicker(
            chosen: _file,
            existing: a?.attachmentName,
            existingSize: a?.attachmentSize,
            onPick: () async {
              final f = await pickFile(context, extensions: _docExtensions, maxMb: 50);
              if (f != null) setState(() => _file = f);
            },
          ),
          const SizedBox(height: 28),
          ElevatedButton(
            onPressed: _saving ? null : _save,
            child: Text(_saving ? 'Menyimpan...' : 'Simpan'),
          ),
        ],
      ),
    );
  }
}
