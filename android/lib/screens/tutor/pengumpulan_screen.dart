import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../core/format.dart';
import '../../core/theme.dart';
import '../../data/repository.dart';
import '../../models/tutor_models.dart';
import '../../widgets/common.dart';
import 'tutor_forms.dart';

/// Detail tugas + daftar kiriman semua siswa, tempat tutor menilai.
class PengumpulanScreen extends StatefulWidget {
  final TutorAssignment assignment;
  final TutorCourse course;

  const PengumpulanScreen({super.key, required this.assignment, required this.course});

  @override
  State<PengumpulanScreen> createState() => _PengumpulanScreenState();
}

class _PengumpulanScreenState extends State<PengumpulanScreen> {
  late TutorAssignment _a = widget.assignment;
  late Future<List<SubmissionRow>> _future = AppConfig.tutor.submissions(_a.id);

  Future<void> _reload() async {
    final f = AppConfig.tutor.submissions(_a.id);
    setState(() {
      _future = f;
    });
    await f;
  }

  Future<void> _edit() async {
    final r = await Navigator.of(context).push<Object?>(
        MaterialPageRoute(builder: (_) => TugasFormScreen(course: widget.course, assignment: _a)));
    if (r is TutorAssignment && mounted) setState(() => _a = r);
  }

  Future<void> _grade(SubmissionRow row) async {
    final saved = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (_) => _GradeSheet(row: row),
    );
    if (saved == true && mounted) _reload();
  }

  @override
  Widget build(BuildContext context) {
    final closed = DateTime.now().isAfter(_a.deadline);
    return Scaffold(
      appBar: AppBar(
        title: const Text('Kiriman Tugas'),
        actions: [IconButton(tooltip: 'Ubah tugas', onPressed: _edit, icon: const Icon(Icons.edit_rounded))],
      ),
      body: RefreshIndicator(
        onRefresh: _reload,
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            AppCard(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(_a.title, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
                  const SizedBox(height: 4),
                  Text('${widget.course.name} · ${widget.course.group}',
                      style: const TextStyle(color: AppColors.textMuted, fontSize: 12.5)),
                  Text('Batas ${dateTime(_a.deadline)}${closed ? ' (sudah lewat)' : ''}',
                      style:
                          TextStyle(color: closed ? AppColors.danger : AppColors.textMuted, fontSize: 12.5)),
                  if (_a.instruction.isNotEmpty) ...[
                    const SizedBox(height: 10),
                    Text(_a.instruction, style: const TextStyle(height: 1.4)),
                  ],
                  if (_a.attachmentName != null) ...[
                    const SizedBox(height: 10),
                    FileTile(
                      name: _a.attachmentName!,
                      size: _a.attachmentSize ?? '',
                      onTap: () => openLink(context, _a.attachmentUrl),
                    ),
                  ],
                ],
              ),
            ),
            const SizedBox(height: 12),
            Loader<List<SubmissionRow>>(
              future: _future,
              builder: (rows) {
                final sent = rows.where((r) => r.submission != null).length;
                final graded = rows.where((r) => r.submission?.score != null).length;
                return Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Padding(
                      padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 6),
                      child: Text('$sent/${rows.length} mengumpulkan · $graded dinilai',
                          style: const TextStyle(fontWeight: FontWeight.w700, color: AppColors.textMuted)),
                    ),
                    if (rows.isEmpty)
                      const Padding(
                        padding: EdgeInsets.all(32),
                        child: Center(child: Text('Belum ada warga belajar aktif di kelas ini')),
                      ),
                    for (final r in rows) ...[
                      _row(r),
                      const SizedBox(height: 8),
                    ],
                  ],
                );
              },
            ),
          ],
        ),
      ),
    );
  }

  Widget _row(SubmissionRow r) {
    final s = r.submission;
    final (label, color) = s == null
        ? ('Belum kirim', AppColors.textMuted)
        : (s.score == null ? ('Perlu dinilai', AppColors.accent) : ('Nilai ${s.score}', AppColors.success));
    return AppCard(
      padding: const EdgeInsets.fromLTRB(14, 12, 10, 12),
      onTap: s == null ? null : () => _grade(r),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(r.name, style: const TextStyle(fontWeight: FontWeight.w700)),
                Text(
                  s == null
                      ? 'NISN ${r.nisn}'
                      : 'Dikirim ${dateTime(s.submittedAt)}${s.late ? ' · terlambat' : ''}',
                  style: TextStyle(
                      color: s?.late == true ? AppColors.danger : AppColors.textMuted, fontSize: 12.5),
                ),
              ],
            ),
          ),
          StatusChip(label: label, color: color),
          if (s != null) const Icon(Icons.chevron_right_rounded, color: AppColors.textMuted),
        ],
      ),
    );
  }
}

class _GradeSheet extends StatefulWidget {
  final SubmissionRow row;

  const _GradeSheet({required this.row});

  @override
  State<_GradeSheet> createState() => _GradeSheetState();
}

class _GradeSheetState extends State<_GradeSheet> {
  late final s = widget.row.submission!;
  late final _score = TextEditingController(text: s.score?.toString());
  late final _feedback = TextEditingController(text: s.feedback);
  bool _saving = false;

  Future<void> _save() async {
    final score = int.tryParse(_score.text.trim());
    if (score == null || score < 0 || score > 100) return showSnack(context, 'Nilai harus angka 0 - 100');
    setState(() => _saving = true);
    try {
      await AppConfig.tutor.grade(s.id, score, _feedback.text.trim());
      if (mounted) Navigator.of(context).pop(true);
    } catch (e) {
      if (mounted) showSnack(context, '$e');
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.fromLTRB(16, 0, 16, MediaQuery.of(context).viewInsets.bottom + 20),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(widget.row.name, style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w800)),
          Text('NISN ${widget.row.nisn}', style: const TextStyle(color: AppColors.textMuted, fontSize: 13)),
          const SizedBox(height: 12),
          FileTile(
            name: s.fileName,
            size: '${s.fileSize} · ketuk untuk membuka',
            onTap: () => openLink(context, s.fileUrl),
            trailing: Icon(Icons.open_in_new_rounded, color: AppColors.primary),
          ),
          const SizedBox(height: 14),
          TextField(
            controller: _score,
            keyboardType: TextInputType.number,
            inputFormatters: [FilteringTextInputFormatter.digitsOnly, LengthLimitingTextInputFormatter(3)],
            decoration:
                const InputDecoration(labelText: 'Nilai (0 - 100)', prefixIcon: Icon(Icons.grade_rounded)),
          ),
          const SizedBox(height: 12),
          TextField(
            controller: _feedback,
            minLines: 2,
            maxLines: 4,
            decoration: const InputDecoration(labelText: 'Catatan untuk siswa (opsional)'),
          ),
          const SizedBox(height: 16),
          ElevatedButton(
            onPressed: _saving ? null : _save,
            child: Text(_saving ? 'Menyimpan...' : (s.score == null ? 'Simpan nilai' : 'Perbarui nilai')),
          ),
        ],
      ),
    );
  }
}
