import 'package:flutter/material.dart';

import '../core/theme.dart';
import '../models/models.dart';
import 'common.dart';

/// Label & warna status absen untuk rekap semester (warga belajar & tutor).
const recapStatusLabel = {'hadir': 'Hadir', 'izin': 'Izin', 'sakit': 'Sakit', 'alpa': 'Alpa'};

Color recapStatusColor(String status) => switch (status) {
      'hadir' => AppColors.success,
      'izin' => AppColors.warning,
      'sakit' => AppColors.purple,
      'alpa' => AppColors.danger,
      _ => AppColors.textMuted,
    };

Color percentColor(int? pct) => pct == null
    ? AppColors.textMuted
    : pct >= 75
        ? AppColors.success
        : (pct >= 50 ? AppColors.warning : AppColors.danger);

/// Dropdown pilih semester, dipasang di atas daftar rekap.
class SemesterPicker extends StatelessWidget {
  final List<SemesterInfo> semesters;
  final SemesterInfo selected;
  final ValueChanged<String> onChanged;

  const SemesterPicker({super.key, required this.semesters, required this.selected, required this.onChanged});

  @override
  Widget build(BuildContext context) {
    final items = [
      ...semesters,
      if (!semesters.any((s) => s.key == selected.key)) selected,
    ];
    return DropdownButtonFormField<String>(
      initialValue: selected.key,
      isExpanded: true,
      decoration: const InputDecoration(
        labelText: 'Semester',
        prefixIcon: Icon(Icons.date_range_rounded),
      ),
      items: [for (final s in items) DropdownMenuItem(value: s.key, child: Text(s.label))],
      onChanged: (v) {
        if (v != null && v != selected.key) onChanged(v);
      },
    );
  }
}

/// Lingkaran persen hadir.
class PercentRing extends StatelessWidget {
  final int? percent;
  final double size;

  const PercentRing({super.key, required this.percent, this.size = 48});

  @override
  Widget build(BuildContext context) {
    final color = percentColor(percent);
    return SizedBox(
      width: size,
      height: size,
      child: Stack(
        fit: StackFit.expand,
        children: [
          CircularProgressIndicator(
            value: (percent ?? 0) / 100,
            strokeWidth: 5,
            backgroundColor: AppColors.border,
            color: color,
          ),
          Center(
            child: Text(percent == null ? '-' : '$percent%',
                style: TextStyle(fontWeight: FontWeight.w800, fontSize: size < 50 ? 12 : 14)),
          ),
        ],
      ),
    );
  }
}

/// Baris kecil H / I / S / A berwarna.
class StatusCountsRow extends StatelessWidget {
  final AttendanceCounts counts;

  const StatusCountsRow({super.key, required this.counts});

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        for (final k in recapStatusLabel.keys) ...[
          Expanded(
            child: Container(
              padding: const EdgeInsets.symmetric(vertical: 6),
              decoration: BoxDecoration(
                color: recapStatusColor(k).withValues(alpha: 0.1),
                borderRadius: BorderRadius.circular(8),
              ),
              child: Column(
                children: [
                  Text('${counts.of(k)}',
                      style: TextStyle(fontWeight: FontWeight.w800, color: recapStatusColor(k))),
                  Text(recapStatusLabel[k]!,
                      style: const TextStyle(fontSize: 11, color: AppColors.textMuted)),
                ],
              ),
            ),
          ),
          if (k != 'alpa') const SizedBox(width: 6),
        ],
      ],
    );
  }
}

/// Kartu ringkasan: total semua mapel di semester itu.
class RecapSummaryCard extends StatelessWidget {
  final String title;
  final AttendanceCounts counts;

  const RecapSummaryCard({super.key, required this.title, required this.counts});

  @override
  Widget build(BuildContext context) {
    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              PercentRing(percent: counts.percent, size: 60),
              const SizedBox(width: 16),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(title, style: const TextStyle(fontWeight: FontWeight.w700)),
                    const SizedBox(height: 2),
                    Text(
                        counts.total == 0
                            ? 'Belum ada pertemuan tercatat'
                            : '${counts.hadir} dari ${counts.total} pertemuan hadir',
                        style: const TextStyle(color: AppColors.textMuted, fontSize: 12.5)),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          StatusCountsRow(counts: counts),
        ],
      ),
    );
  }
}

/// Jumlahkan beberapa rekap jadi satu (dipakai untuk total semua mapel).
AttendanceCounts sumCounts(Iterable<AttendanceCounts> list) {
  var h = 0, i = 0, s = 0, a = 0;
  for (final c in list) {
    h += c.hadir;
    i += c.izin;
    s += c.sakit;
    a += c.alpa;
  }
  final total = h + i + s + a;
  return AttendanceCounts(
      hadir: h, izin: i, sakit: s, alpa: a, total: total, percent: total == 0 ? null : (h * 100 / total).round());
}
