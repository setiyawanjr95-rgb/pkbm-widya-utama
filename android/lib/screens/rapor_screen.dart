import 'package:flutter/material.dart';

import '../core/theme.dart';
import '../data/repository.dart';
import '../models/models.dart';
import '../models/report_models.dart';
import '../widgets/attendance_recap.dart';
import '../widgets/common.dart';

Color predicateColor(String? p) => switch (p) {
      'A' => AppColors.success,
      'B' => AppColors.primary,
      'C' => AppColors.warning,
      'D' => AppColors.danger,
      _ => AppColors.textMuted,
    };

/// Rapor warga belajar: nilai akhir per mapel satu semester (bobot Tugas/Kuis/Ujian dari server).
class RaporScreen extends StatefulWidget {
  const RaporScreen({super.key});

  @override
  State<RaporScreen> createState() => _RaporScreenState();
}

class _RaporScreenState extends State<RaporScreen> {
  String? _semester;
  late Future<ReportCardData> _future = AppConfig.repository.reportCard();

  Future<void> _load([String? semester]) async {
    final f = AppConfig.repository.reportCard(semester: semester ?? _semester);
    setState(() {
      _semester = semester ?? _semester;
      _future = f;
    });
    await f;
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Rapor')),
      body: Loader<ReportCardData>(
        future: _future,
        builder: (r) => RefreshIndicator(
          onRefresh: _load,
          child: ListView(
            padding: const EdgeInsets.all(16),
            children: [
              SemesterPicker(semesters: r.semesters, selected: r.semester, onChanged: _load),
              const SizedBox(height: 12),
              Container(
                padding: const EdgeInsets.all(16),
                decoration: BoxDecoration(
                  gradient: LinearGradient(colors: [AppColors.primary, AppColors.primaryDark]),
                  borderRadius: BorderRadius.circular(16),
                ),
                child: Row(
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Text('Rata-rata nilai akhir',
                              style: TextStyle(color: Colors.white, fontWeight: FontWeight.w600)),
                          const SizedBox(height: 4),
                          Text('Sakit ${r.sakit} · Izin ${r.izin} · Alpa ${r.alpa}',
                              style: const TextStyle(color: Colors.white70, fontSize: 12.5)),
                        ],
                      ),
                    ),
                    Text(r.average == null ? '-' : '${r.average}',
                        style: const TextStyle(
                            color: Colors.white, fontSize: 28, fontWeight: FontWeight.w800)),
                  ],
                ),
              ),
              const SizedBox(height: 16),
              if (r.courses.isEmpty)
                const Padding(
                  padding: EdgeInsets.all(32),
                  child: Center(child: Text('Belum ada mata pelajaran')),
                ),
              for (final c in r.courses) ...[_course(c), const SizedBox(height: 10)],
              if (r.note != null && r.note!.isNotEmpty) ...[
                const SizedBox(height: 6),
                AppCard(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text('Catatan tutor', style: TextStyle(fontWeight: FontWeight.w700)),
                      const SizedBox(height: 6),
                      Text(r.note!),
                    ],
                  ),
                ),
              ],
              const Padding(
                padding: EdgeInsets.fromLTRB(4, 12, 4, 0),
                child: Text(
                  'Nilai akhir = rata-rata Tugas, Kuis, dan Ujian sesuai bobot tiap mapel. '
                  'Selama semester berjalan nilainya masih bisa berubah. '
                  'Predikat: A ≥ 90, B ≥ 80, C ≥ KKM, D di bawah KKM.',
                  style: TextStyle(color: AppColors.textMuted, fontSize: 12),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  static String _fmt(num? v) => v == null ? '-' : '${v.round()}';

  Widget _course(ReportCourse c) {
    final color = predicateColor(c.predicate);
    return AppCard(
      padding: const EdgeInsets.all(12),
      child: Column(
        children: [
          Row(
            children: [
              IconBadge(icon: iconFromKey(c.icon), color: colorFromKey(c.color)),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(c.courseName, style: const TextStyle(fontWeight: FontWeight.w700)),
                    Text('KKM ${c.kkm}',
                        style: const TextStyle(color: AppColors.textMuted, fontSize: 12)),
                  ],
                ),
              ),
              Column(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  Text(c.finalScore == null ? '-' : '${c.finalScore}',
                      style: TextStyle(fontSize: 22, fontWeight: FontWeight.w800, color: color)),
                  if (c.predicate != null)
                    Text('${c.predicate} · ${c.predicateLabel ?? ''}',
                        style: TextStyle(fontSize: 11.5, fontWeight: FontWeight.w600, color: color)),
                ],
              ),
            ],
          ),
          const SizedBox(height: 10),
          Row(
            children: [
              _part('Tugas', c.tugas, c.weightTugas),
              _part('Kuis', c.kuis, c.weightKuis),
              _part('Ujian', c.ujian, c.weightUjian),
            ],
          ),
        ],
      ),
    );
  }

  Widget _part(String label, num? value, int weight) => Expanded(
        child: Container(
          margin: const EdgeInsets.symmetric(horizontal: 3),
          padding: const EdgeInsets.symmetric(vertical: 8),
          decoration: BoxDecoration(
            color: AppColors.background,
            borderRadius: BorderRadius.circular(10),
          ),
          child: Column(
            children: [
              Text(_fmt(value), style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
              Text('$label · $weight%',
                  style: const TextStyle(color: AppColors.textMuted, fontSize: 11)),
            ],
          ),
        ),
      );
}
