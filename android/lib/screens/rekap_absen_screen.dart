import 'package:flutter/material.dart';

import '../core/format.dart';
import '../core/theme.dart';
import '../data/repository.dart';
import '../models/models.dart';
import '../widgets/attendance_recap.dart';
import '../widgets/common.dart';

/// Rekap kehadiran warga belajar per mata pelajaran dalam satu semester.
class RekapAbsenScreen extends StatefulWidget {
  const RekapAbsenScreen({super.key});

  @override
  State<RekapAbsenScreen> createState() => _RekapAbsenScreenState();
}

class _RekapAbsenScreenState extends State<RekapAbsenScreen> {
  String? _semester;
  late Future<AttendanceRecap> _future = AppConfig.repository.attendanceRecap();

  Future<void> _load([String? semester]) async {
    final f = AppConfig.repository.attendanceRecap(semester: semester ?? _semester);
    setState(() {
      _semester = semester ?? _semester;
      _future = f;
    });
    await f;
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Rekap Kehadiran')),
      body: Loader<AttendanceRecap>(
        future: _future,
        builder: (r) {
          final sem = r.semester;
          return RefreshIndicator(
            onRefresh: _load,
            child: ListView(
              padding: const EdgeInsets.all(16),
              children: [
                SemesterPicker(semesters: r.semesters, selected: sem, onChanged: _load),
                if (sem.start != null && sem.end != null)
                  Padding(
                    padding: const EdgeInsets.fromLTRB(4, 8, 4, 0),
                    child: Text('${shortDate(sem.start!)} - ${shortDate(sem.end!)}',
                        style: const TextStyle(color: AppColors.textMuted, fontSize: 12.5)),
                  ),
                const SizedBox(height: 12),
                RecapSummaryCard(
                    title: 'Semua mapel', counts: sumCounts(r.courses.map((c) => c.counts))),
                const SizedBox(height: 16),
                const Text('Per mata pelajaran',
                    style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
                const SizedBox(height: 8),
                if (r.courses.isEmpty)
                  const Padding(
                    padding: EdgeInsets.all(32),
                    child: Center(child: Text('Belum ada mata pelajaran')),
                  ),
                for (final c in r.courses) ...[
                  _CourseRecapCard(item: c),
                  const SizedBox(height: 10),
                ],
                const Padding(
                  padding: EdgeInsets.fromLTRB(4, 4, 4, 0),
                  child: Text(
                    'Jadwal yang sudah selesai tanpa absen dihitung alpa. '
                    'Kalau ada yang salah, hubungi tutor atau admin.',
                    style: TextStyle(color: AppColors.textMuted, fontSize: 12),
                  ),
                ),
              ],
            ),
          );
        },
      ),
    );
  }
}

class _CourseRecapCard extends StatelessWidget {
  final CourseAttendance item;

  const _CourseRecapCard({required this.item});

  @override
  Widget build(BuildContext context) {
    final c = item.counts;
    return AppCard(
      child: Column(
        children: [
          Row(
            children: [
              IconBadge(icon: iconFromKey(item.icon), color: colorFromKey(item.color)),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(item.courseName, style: const TextStyle(fontWeight: FontWeight.w700)),
                    Text(c.total == 0 ? 'Belum ada pertemuan' : '${c.total} pertemuan',
                        style: const TextStyle(color: AppColors.textMuted, fontSize: 12.5)),
                  ],
                ),
              ),
              PercentRing(percent: c.percent),
            ],
          ),
          if (c.total > 0) ...[
            const SizedBox(height: 10),
            StatusCountsRow(counts: c),
          ],
        ],
      ),
    );
  }
}
