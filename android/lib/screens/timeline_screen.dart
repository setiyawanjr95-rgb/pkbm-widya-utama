import 'package:flutter/material.dart';

import '../core/format.dart';
import '../core/theme.dart';
import '../data/repository.dart';
import '../models/forum_models.dart';
import '../models/models.dart';
import '../widgets/common.dart';
import 'tugas_screen.dart';
import 'ujian_screen.dart';

/// Buka tugas/ujian dari baris timeline. [assignments] dipakai untuk mencari data tugasnya.
Future<void> openTimelineItem(BuildContext context, TimelineItem item, List<Assignment> assignments) async {
  final nav = Navigator.of(context);
  if (item.type == 'ujian') {
    await nav.push(MaterialPageRoute(builder: (_) => const UjianListScreen()));
    return;
  }
  final a = assignments.where((a) => a.id == item.id).firstOrNull;
  if (a == null) return showSnack(context, 'Tugas tidak ditemukan');
  await nav.push(MaterialPageRoute(builder: (_) => TugasDetailScreen(assignment: a)));
}

/// Satu baris tenggat: ikon tugas/ujian, mapel, waktu, dan status.
class TimelineTile extends StatelessWidget {
  final TimelineItem item;
  final VoidCallback onTap;

  const TimelineTile({super.key, required this.item, required this.onTap});

  @override
  Widget build(BuildContext context) {
    final isExam = item.type == 'ujian';
    final (label, color) = switch (item.status) {
      'selesai' => ('Selesai', AppColors.success),
      'terlambat' => (isExam ? 'Terlewat' : 'Terlambat', AppColors.danger),
      'akan_datang' => ('Belum dibuka', AppColors.textMuted),
      _ => (_left(item.dueAt), AppColors.warning),
    };
    final when = isExam
        ? (item.status == 'akan_datang' && item.startsAt != null
            ? 'Dibuka ${dateTime(item.startsAt!)}'
            : 'Ditutup ${dateTime(item.dueAt)}')
        : 'Batas ${dateTime(item.dueAt)}';
    return AppCard(
      padding: const EdgeInsets.all(12),
      onTap: onTap,
      child: Row(
        children: [
          IconBadge(
            icon: isExam ? Icons.timer_rounded : Icons.assignment_rounded,
            color: item.done ? AppColors.success : (isExam ? AppColors.purple : AppColors.accent),
            size: 40,
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(item.title,
                    style: TextStyle(
                      fontWeight: FontWeight.w700,
                      fontSize: 14,
                      color: item.done ? AppColors.textMuted : null,
                    )),
                const SizedBox(height: 2),
                Text('${isExam ? 'Ujian' : 'Tugas'} · ${item.courseName}',
                    style: const TextStyle(color: AppColors.textMuted, fontSize: 12)),
                Text(when, style: const TextStyle(color: AppColors.textMuted, fontSize: 12)),
              ],
            ),
          ),
          const SizedBox(width: 8),
          StatusChip(label: label, color: color, icon: item.done ? Icons.check_rounded : null),
        ],
      ),
    );
  }

  /// "Sisa 3 jam" / "Sisa 2 hari".
  static String _left(DateTime due) {
    final d = due.difference(DateTime.now());
    if (d.inMinutes < 60) return 'Sisa ${d.inMinutes.clamp(1, 59)} menit';
    if (d.inHours < 24) return 'Sisa ${d.inHours} jam';
    return 'Sisa ${d.inDays} hari';
  }
}

/// Semua tenggat dikelompokkan: Terlambat, Hari ini, Minggu ini, Nanti, Sudah selesai.
class TimelineScreen extends StatefulWidget {
  const TimelineScreen({super.key});

  @override
  State<TimelineScreen> createState() => _TimelineScreenState();
}

class _TimelineScreenState extends State<TimelineScreen> {
  late Future<List<dynamic>> _future = _load();

  Future<List<dynamic>> _load() =>
      Future.wait([AppConfig.repository.timeline(), AppConfig.repository.assignments()]);

  void _reload() {
    final next = _load();
    setState(() {
      _future = next;
    });
  }

  static String _group(TimelineItem t, DateTime now) {
    if (t.done) return 'Sudah selesai';
    if (t.status == 'terlambat') return 'Terlambat';
    final today = DateTime(now.year, now.month, now.day);
    final due = DateTime(t.dueAt.year, t.dueAt.month, t.dueAt.day);
    final days = due.difference(today).inDays;
    if (days <= 0) return 'Hari ini';
    if (days <= 7) return 'Minggu ini';
    return 'Nanti';
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Tenggat')),
      body: RefreshIndicator(
        onRefresh: () async => _reload(),
        child: Loader<List<dynamic>>(
          future: _future,
          builder: (data) {
            final items = data[0] as List<TimelineItem>;
            final tasks = data[1] as List<Assignment>;
            final now = DateTime.now();
            const order = ['Terlambat', 'Hari ini', 'Minggu ini', 'Nanti', 'Sudah selesai'];
            final groups = <String, List<TimelineItem>>{for (final g in order) g: []};
            for (final t in items) {
              groups[_group(t, now)]!.add(t);
            }
            // Yang sudah selesai: terbaru di atas.
            groups['Sudah selesai'] = groups['Sudah selesai']!.reversed.toList();
            if (items.isEmpty) {
              return ListView(children: const [
                Padding(
                  padding: EdgeInsets.all(40),
                  child: Center(child: Text('Belum ada tugas atau ujian 🎉')),
                ),
              ]);
            }
            return ListView(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
              children: [
                for (final g in order)
                  if (groups[g]!.isNotEmpty) ...[
                    Padding(
                      padding: const EdgeInsets.fromLTRB(4, 12, 4, 8),
                      child: Text('$g (${groups[g]!.length})',
                          style: TextStyle(
                            fontWeight: FontWeight.w800,
                            color: g == 'Terlambat' ? AppColors.danger : AppColors.textMuted,
                          )),
                    ),
                    for (final t in groups[g]!) ...[
                      TimelineTile(
                        item: t,
                        onTap: () async {
                          await openTimelineItem(context, t, tasks);
                          _reload();
                        },
                      ),
                      const SizedBox(height: 10),
                    ],
                  ],
              ],
            );
          },
        ),
      ),
    );
  }
}
