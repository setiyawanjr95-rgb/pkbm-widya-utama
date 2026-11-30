import 'package:flutter/material.dart';

import '../../core/format.dart';
import '../../core/theme.dart';
import '../../data/repository.dart';
import '../../models/tutor_models.dart';
import '../../widgets/attendance_recap.dart';
import '../../widgets/common.dart';

/// Rekap absen per semester untuk mapel yang diampu: satu baris per warga belajar.
class RekapAbsenTutorScreen extends StatefulWidget {
  /// Mapel yang langsung dibuka, null = mapel pertama.
  final int? courseId;

  const RekapAbsenTutorScreen({super.key, this.courseId});

  @override
  State<RekapAbsenTutorScreen> createState() => _RekapAbsenTutorScreenState();
}

class _RekapAbsenTutorScreenState extends State<RekapAbsenTutorScreen> {
  List<TutorCourse>? _courses;
  int? _courseId;
  String? _semester;
  Future<CourseAttendanceRecap>? _future;
  Object? _error;

  @override
  void initState() {
    super.initState();
    _init();
  }

  Future<void> _init() async {
    try {
      final courses = await AppConfig.tutor.courses();
      if (!mounted) return;
      setState(() {
        _courses = courses;
        _courseId = courses.any((c) => c.id == widget.courseId)
            ? widget.courseId
            : (courses.isEmpty ? null : courses.first.id);
      });
      if (_courseId != null) _load();
    } catch (e) {
      if (mounted) setState(() => _error = e);
    }
  }

  Future<void> _load() async {
    final f = AppConfig.tutor.attendanceRecap(_courseId!, semester: _semester);
    setState(() => _future = f);
    await f;
  }

  @override
  Widget build(BuildContext context) {
    final courses = _courses;
    return Scaffold(
      appBar: AppBar(title: const Text('Rekap Absen Semester')),
      body: courses == null
          ? Center(
              child: _error != null
                  ? Padding(padding: const EdgeInsets.all(24), child: Text('$_error'))
                  : const CircularProgressIndicator())
          : courses.isEmpty
              ? const Center(child: Text('Belum ada mapel yang kamu ampu'))
              : RefreshIndicator(
                  onRefresh: _load,
                  child: ListView(
                    padding: const EdgeInsets.all(16),
                    children: [
                      DropdownButtonFormField<int>(
                        initialValue: _courseId,
                        isExpanded: true,
                        decoration: const InputDecoration(
                          labelText: 'Mata pelajaran',
                          prefixIcon: Icon(Icons.menu_book_rounded),
                        ),
                        items: [
                          for (final c in courses)
                            DropdownMenuItem(value: c.id, child: Text('${c.name} · ${c.group}')),
                        ],
                        onChanged: (v) {
                          if (v == null || v == _courseId) return;
                          _courseId = v;
                          _load();
                        },
                      ),
                      const SizedBox(height: 12),
                      if (_future != null)
                        FutureBuilder<CourseAttendanceRecap>(
                          future: _future,
                          builder: (context, snap) {
                            if (snap.hasError) {
                              return Padding(
                                  padding: const EdgeInsets.all(24), child: Text('${snap.error}'));
                            }
                            if (!snap.hasData) {
                              return const Padding(
                                padding: EdgeInsets.all(32),
                                child: Center(child: CircularProgressIndicator()),
                              );
                            }
                            return _content(snap.data!);
                          },
                        ),
                    ],
                  ),
                ),
    );
  }

  Widget _content(CourseAttendanceRecap r) {
    final sem = r.semester;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        SemesterPicker(
          semesters: r.semesters,
          selected: sem,
          onChanged: (key) {
            _semester = key;
            _load();
          },
        ),
        Padding(
          padding: const EdgeInsets.fromLTRB(4, 8, 4, 0),
          child: Text(
            [
              if (sem.start != null && sem.end != null) '${shortDate(sem.start!)} - ${shortDate(sem.end!)}',
              '${r.meetings} pertemuan wajib absen sudah selesai',
            ].join(' · '),
            style: const TextStyle(color: AppColors.textMuted, fontSize: 12.5),
          ),
        ),
        const SizedBox(height: 12),
        RecapSummaryCard(
            title: 'Rata-rata kelas', counts: sumCounts(r.students.map((s) => s.counts))),
        const SizedBox(height: 16),
        Text('Warga belajar (${r.students.length})',
            style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
        const SizedBox(height: 8),
        if (r.students.isEmpty)
          const Padding(
            padding: EdgeInsets.all(32),
            child: Center(child: Text('Belum ada warga belajar aktif di kelas ini')),
          ),
        for (final s in r.students) ...[
          AppCard(
            padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
            child: Column(
              children: [
                Row(
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(s.name, style: const TextStyle(fontWeight: FontWeight.w700)),
                          Text('NISN ${s.nisn} · ${s.counts.total} pertemuan',
                              style: const TextStyle(color: AppColors.textMuted, fontSize: 12)),
                        ],
                      ),
                    ),
                    PercentRing(percent: s.counts.percent, size: 44),
                  ],
                ),
                const SizedBox(height: 8),
                StatusCountsRow(counts: s.counts),
              ],
            ),
          ),
          const SizedBox(height: 8),
        ],
      ],
    );
  }
}
