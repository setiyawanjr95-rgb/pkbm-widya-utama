import 'package:flutter/material.dart';

import '../../core/format.dart';
import '../../core/theme.dart';
import '../../data/repository.dart';
import '../../models/tutor_models.dart';
import '../../widgets/common.dart';
import '../forum_screen.dart';
import 'pengumpulan_screen.dart';
import 'tutor_forms.dart';

/// Tab Kelas: mapel yang diampu tutor.
class TutorKelasScreen extends StatefulWidget {
  const TutorKelasScreen({super.key});

  @override
  State<TutorKelasScreen> createState() => _TutorKelasScreenState();
}

class _TutorKelasScreenState extends State<TutorKelasScreen> {
  int _tab = 0;
  late Future<List<TutorCourse>> _future = AppConfig.tutor.courses();

  Future<void> _reload() async {
    final f = AppConfig.tutor.courses();
    setState(() {
      _future = f;
    });
    await f;
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Kelas yang Diampu'), automaticallyImplyLeading: false),
      body: Loader<List<TutorCourse>>(
        future: _future,
        builder: (all) {
          final list = all.where((c) => c.finished == (_tab == 1)).toList();
          return RefreshIndicator(
            onRefresh: _reload,
            child: ListView(
              padding: const EdgeInsets.all(16),
              children: [
                SegmentTabs(
                  tabs: const ['Aktif', 'Selesai'],
                  index: _tab,
                  onChanged: (i) => setState(() => _tab = i),
                ),
                const SizedBox(height: 16),
                if (list.isEmpty)
                  const Padding(
                    padding: EdgeInsets.all(32),
                    child: Center(child: Text('Belum ada mapel', textAlign: TextAlign.center)),
                  ),
                for (final c in list) ...[
                  AppCard(
                    onTap: () async {
                      await Navigator.of(context)
                          .push(MaterialPageRoute(builder: (_) => TutorCourseScreen(course: c)));
                      if (mounted) _reload();
                    },
                    child: Row(
                      children: [
                        IconBadge(icon: c.icon, color: c.color, size: 48),
                        const SizedBox(width: 12),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(c.name, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
                              Text(c.group,
                                  style: const TextStyle(color: AppColors.textMuted, fontSize: 12.5)),
                              const SizedBox(height: 6),
                              Text(
                                '${c.totalSiswa} siswa · ${c.totalMateri} materi · ${c.totalTugas} tugas',
                                style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600),
                              ),
                            ],
                          ),
                        ),
                        if (c.belumDinilai > 0)
                          StatusChip(label: '${c.belumDinilai} dinilai', color: AppColors.accent),
                        const Icon(Icons.chevron_right_rounded, color: AppColors.textMuted),
                      ],
                    ),
                  ),
                  const SizedBox(height: 12),
                ],
              ],
            ),
          );
        },
      ),
    );
  }
}

/// Detail mapel: kelola materi, tugas, dan lihat daftar siswa.
class TutorCourseScreen extends StatefulWidget {
  final TutorCourse course;
  final int initialTab;

  const TutorCourseScreen({super.key, required this.course, this.initialTab = 0});

  @override
  State<TutorCourseScreen> createState() => _TutorCourseScreenState();
}

class _TutorCourseScreenState extends State<TutorCourseScreen> {
  late int _tab = widget.initialTab;
  late Future<List<TutorMaterial>> _materials;
  late Future<List<TutorAssignment>> _assignments;
  late Future<List<TutorStudent>> _students;

  int get _id => widget.course.id;

  @override
  void initState() {
    super.initState();
    _materials = AppConfig.tutor.materials(_id);
    _assignments = AppConfig.tutor.assignments(_id);
    _students = AppConfig.tutor.students(_id);
  }

  void _reload() => setState(() {
        _materials = AppConfig.tutor.materials(_id);
        _assignments = AppConfig.tutor.assignments(_id);
      });

  Future<void> _open(Widget page) async {
    await Navigator.of(context).push<Object?>(MaterialPageRoute(builder: (_) => page));
    if (mounted) _reload();
  }

  @override
  Widget build(BuildContext context) {
    final c = widget.course;
    return Scaffold(
      appBar: AppBar(
        title: Text(c.name),
        actions: [
          IconButton(
            tooltip: 'Diskusi',
            icon: const Icon(Icons.forum_rounded),
            onPressed: () => Navigator.of(context)
                .push(MaterialPageRoute(builder: (_) => ForumTopicsScreen(courseId: c.id, courseName: c.name))),
          ),
        ],
      ),
      floatingActionButton: _tab == 2
          ? null
          : FloatingActionButton.extended(
              backgroundColor: AppColors.accent,
              foregroundColor: Colors.white,
              onPressed: () => _open(_tab == 0 ? MateriFormScreen(course: c) : TugasFormScreen(course: c)),
              icon: const Icon(Icons.add_rounded),
              label: Text(_tab == 0 ? 'Materi' : 'Tugas'),
            ),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 8),
            child: Column(
              children: [
                Row(
                  children: [
                    IconBadge(icon: c.icon, color: c.color),
                    const SizedBox(width: 10),
                    Expanded(
                      child: Text(c.group,
                          style: const TextStyle(color: AppColors.textMuted, fontWeight: FontWeight.w600)),
                    ),
                  ],
                ),
                const SizedBox(height: 12),
                SegmentTabs(
                  tabs: const ['Materi', 'Tugas', 'Siswa'],
                  index: _tab,
                  onChanged: (i) => setState(() => _tab = i),
                ),
              ],
            ),
          ),
          Expanded(
            child: switch (_tab) {
              0 => _materialList(),
              1 => _assignmentList(),
              _ => _studentList(),
            },
          ),
        ],
      ),
    );
  }

  Widget _empty(String text) => ListView(children: [
        Padding(
            padding: const EdgeInsets.all(40), child: Center(child: Text(text, textAlign: TextAlign.center))),
      ]);

  Widget _materialList() => Loader<List<TutorMaterial>>(
        future: _materials,
        builder: (list) => list.isEmpty
            ? _empty('Belum ada materi.\nTekan tombol + Materi untuk menambah.')
            : ListView.separated(
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 96),
                itemCount: list.length,
                separatorBuilder: (_, __) => const SizedBox(height: 10),
                itemBuilder: (_, i) {
                  final m = list[i];
                  final (icon, color) = switch (m.type) {
                    'video' => (Icons.play_circle_rounded, AppColors.danger),
                    'quiz' => (Icons.quiz_rounded, AppColors.success),
                    'h5p' => (Icons.extension_rounded, AppColors.purple),
                    _ => (Icons.picture_as_pdf_rounded, AppColors.primary),
                  };
                  return AppCard(
                    onTap: () => _open(MateriFormScreen(course: widget.course, material: m)),
                    child: Row(
                      children: [
                        IconBadge(icon: icon, color: color),
                        const SizedBox(width: 12),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(m.title, style: const TextStyle(fontWeight: FontWeight.w700)),
                              Text('${m.meta} · ${m.doneCount} siswa selesai',
                                  style: const TextStyle(color: AppColors.textMuted, fontSize: 12.5)),
                            ],
                          ),
                        ),
                        if (m.previewUrl != null)
                          IconButton(
                            tooltip: 'Buka',
                            icon: const Icon(Icons.open_in_new_rounded, color: AppColors.textMuted),
                            onPressed: () => openLink(context, m.previewUrl),
                          ),
                      ],
                    ),
                  );
                },
              ),
      );

  Widget _assignmentList() => Loader<List<TutorAssignment>>(
        future: _assignments,
        builder: (list) => list.isEmpty
            ? _empty('Belum ada tugas.\nTekan tombol + Tugas untuk membuat.')
            : ListView.separated(
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 96),
                itemCount: list.length,
                separatorBuilder: (_, __) => const SizedBox(height: 10),
                itemBuilder: (_, i) {
                  final a = list[i];
                  final closed = DateTime.now().isAfter(a.deadline);
                  return AppCard(
                    onTap: () => _open(PengumpulanScreen(assignment: a, course: widget.course)),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            Expanded(
                              child: Text(a.title, style: const TextStyle(fontWeight: FontWeight.w700)),
                            ),
                            if (a.belumDinilai > 0)
                              StatusChip(label: '${a.belumDinilai} belum dinilai', color: AppColors.accent),
                          ],
                        ),
                        const SizedBox(height: 4),
                        Text('Batas ${dateTime(a.deadline)}${closed ? ' (lewat)' : ''}',
                            style: TextStyle(
                                color: closed ? AppColors.danger : AppColors.textMuted, fontSize: 12.5)),
                        const SizedBox(height: 10),
                        ProgressBar(value: a.totalSiswa == 0 ? 0 : a.dikumpulkan / a.totalSiswa),
                        const SizedBox(height: 6),
                        Text('${a.dikumpulkan} dari ${a.totalSiswa} siswa sudah mengumpulkan',
                            style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600)),
                      ],
                    ),
                  );
                },
              ),
      );

  Widget _studentList() => Loader<List<TutorStudent>>(
        future: _students,
        builder: (list) => list.isEmpty
            ? _empty('Belum ada warga belajar aktif di ${widget.course.group}')
            : ListView.separated(
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
                itemCount: list.length,
                separatorBuilder: (_, __) => const SizedBox(height: 8),
                itemBuilder: (_, i) {
                  final s = list[i];
                  return AppCard(
                    padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                    child: Row(
                      children: [
                        CircleAvatar(
                          backgroundColor: AppColors.primaryLight,
                          child: Text(s.name.isEmpty ? '?' : s.name[0].toUpperCase(),
                              style: TextStyle(color: AppColors.primary, fontWeight: FontWeight.w800)),
                        ),
                        const SizedBox(width: 12),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(s.name, style: const TextStyle(fontWeight: FontWeight.w700)),
                              Text('NISN ${s.nisn}',
                                  style: const TextStyle(color: AppColors.textMuted, fontSize: 12.5)),
                              if (s.materialsTotal > 0) ...[
                                const SizedBox(height: 6),
                                ProgressBar(
                                    value: s.progress / 100,
                                    color: s.progress >= 75
                                        ? AppColors.success
                                        : (s.progress >= 40 ? AppColors.warning : AppColors.danger)),
                                const SizedBox(height: 3),
                                Text(
                                    'Materi ${s.materialsDone}/${s.materialsTotal} selesai (${s.progress}%)'
                                    '${s.lastDoneAt == null ? '' : ' · terakhir ${shortDate(s.lastDoneAt!)}'}',
                                    style: const TextStyle(color: AppColors.textMuted, fontSize: 12)),
                              ],
                            ],
                          ),
                        ),
                        if (s.phone.isNotEmpty)
                          IconButton(
                            tooltip: 'Hubungi',
                            icon: const Icon(Icons.phone_rounded, color: AppColors.success),
                            onPressed: () =>
                                openLink(context, 'tel:${s.phone.replaceAll(RegExp(r'[^0-9+]'), '')}'),
                          ),
                      ],
                    ),
                  );
                },
              ),
      );
}
