import 'package:flutter/material.dart';

import '../../core/format.dart';
import '../../core/theme.dart';
import '../../data/repository.dart';
import '../../models/tutor_models.dart';
import '../../widgets/common.dart';
import 'rekap_absen_tutor_screen.dart';

const attendanceLabels = {'hadir': 'Hadir', 'izin': 'Izin', 'sakit': 'Sakit', 'alpa': 'Alpa'};

Color attendanceColor(String? status) => switch (status) {
      'hadir' => AppColors.success,
      'izin' => AppColors.warning,
      'sakit' => AppColors.primary,
      'alpa' => AppColors.danger,
      _ => AppColors.textMuted,
    };

/// Kartu jadwal mengajar (dipakai di Beranda & daftar jadwal).
class TutorScheduleCard extends StatelessWidget {
  final TutorSchedule schedule;
  final VoidCallback onTap;

  const TutorScheduleCard({super.key, required this.schedule, required this.onTap});

  @override
  Widget build(BuildContext context) {
    final s = schedule;
    final now = DateTime.now();
    final live = now.isAfter(s.startAt.subtract(const Duration(minutes: 15))) && now.isBefore(s.endAt);
    return AppCard(
      onTap: onTap,
      child: Row(
        children: [
          Container(
            width: 52,
            padding: const EdgeInsets.symmetric(vertical: 8),
            decoration: BoxDecoration(
              color: live ? AppColors.success.withValues(alpha: 0.12) : AppColors.primaryLight,
              borderRadius: BorderRadius.circular(12),
            ),
            child: Column(
              children: [
                Text(dayShort(s.date),
                    style: TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                        color: live ? AppColors.success : AppColors.primary)),
                Text('${s.date.day}',
                    style: TextStyle(
                        fontSize: 20,
                        fontWeight: FontWeight.w800,
                        color: live ? AppColors.success : AppColors.primary)),
              ],
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(s.courseName, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14.5)),
                const SizedBox(height: 2),
                Text('${s.group} · ${s.time}',
                    style: const TextStyle(color: AppColors.textMuted, fontSize: 12.5)),
                Text(
                    s.meetingUrl == null || s.room.toLowerCase().contains('online')
                        ? s.room
                        : (s.room == '-' ? 'Online' : 'Online · ${s.room}'),
                    style: const TextStyle(color: AppColors.textMuted, fontSize: 12.5)),
              ],
            ),
          ),
          Column(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              if (live) const StatusChip(label: 'Berlangsung', color: AppColors.success),
              if (live) const SizedBox(height: 4),
              if (s.trackAttendance || s.tercatat > 0)
                Text('${s.hadir}/${s.totalSiswa} hadir',
                    style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600)),
            ],
          ),
          const Icon(Icons.chevron_right_rounded, color: AppColors.textMuted),
        ],
      ),
    );
  }
}

/// Tab Absensi: semua jadwal mengajar, pilih satu untuk mengisi absen.
class TutorJadwalScreen extends StatefulWidget {
  const TutorJadwalScreen({super.key});

  @override
  State<TutorJadwalScreen> createState() => _TutorJadwalScreenState();
}

class _TutorJadwalScreenState extends State<TutorJadwalScreen> {
  int _tab = 0;
  late Future<List<TutorSchedule>> _future = AppConfig.tutor.schedules();

  Future<void> _reload() async {
    final f = AppConfig.tutor.schedules();
    setState(() {
      _future = f;
    });
    await f;
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Jadwal & Absensi'),
        automaticallyImplyLeading: false,
        actions: [
          TextButton.icon(
            onPressed: () =>
                Navigator.of(context).push(MaterialPageRoute(builder: (_) => const RekapAbsenTutorScreen())),
            icon: const Icon(Icons.bar_chart_rounded),
            label: const Text('Rekap'),
          ),
        ],
      ),
      body: Loader<List<TutorSchedule>>(
        future: _future,
        builder: (all) {
          final today = DateTime.now();
          final startToday = DateTime(today.year, today.month, today.day);
          final list = _tab == 0
              ? all.where((s) => !s.date.isBefore(startToday)).toList()
              : all.where((s) => s.date.isBefore(startToday)).toList().reversed.toList();
          final children = <Widget>[];
          DateTime? lastDate;
          for (final s in list) {
            if (lastDate == null || s.date != lastDate) {
              lastDate = s.date;
              children.add(Padding(
                padding: const EdgeInsets.fromLTRB(4, 12, 4, 8),
                child: Text(
                    s.isToday
                        ? 'Hari ini · ${shortDate(s.date)}'
                        : '${dayShort(s.date)}, ${shortDate(s.date)}',
                    style: const TextStyle(fontWeight: FontWeight.w700, color: AppColors.textMuted)),
              ));
            }
            children.add(Padding(
              padding: const EdgeInsets.only(bottom: 10),
              child: TutorScheduleCard(
                schedule: s,
                onTap: () async {
                  await Navigator.of(context)
                      .push(MaterialPageRoute(builder: (_) => AbsenScreen(scheduleId: s.id)));
                  if (mounted) _reload();
                },
              ),
            ));
          }
          return RefreshIndicator(
            onRefresh: _reload,
            child: ListView(
              padding: const EdgeInsets.all(16),
              children: [
                SegmentTabs(
                  tabs: const ['Mendatang', 'Sudah lewat'],
                  index: _tab,
                  onChanged: (i) => setState(() => _tab = i),
                ),
                if (list.isEmpty)
                  const Padding(
                    padding: EdgeInsets.all(32),
                    child: Center(child: Text('Belum ada jadwal')),
                  ),
                ...children,
              ],
            ),
          );
        },
      ),
    );
  }
}

/// Isi / koreksi absen semua warga belajar untuk satu jadwal.
class AbsenScreen extends StatefulWidget {
  final int scheduleId;

  const AbsenScreen({super.key, required this.scheduleId});

  @override
  State<AbsenScreen> createState() => _AbsenScreenState();
}

class _AbsenScreenState extends State<AbsenScreen> {
  AttendanceSheet? _sheet;
  Object? _error;
  final Map<int, String> _changes = {};
  bool _saving = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final sheet = await AppConfig.tutor.attendance(widget.scheduleId);
      if (mounted) setState(() => _sheet = sheet);
    } catch (e) {
      if (mounted) setState(() => _error = e);
    }
  }

  String? _status(AttendanceRow r) => _changes[r.studentId] ?? r.status;

  void _set(AttendanceRow r, String status) => setState(() {
        if (r.status == status) {
          _changes.remove(r.studentId);
        } else {
          _changes[r.studentId] = status;
        }
      });

  void _allPresent() {
    for (final r in _sheet!.students) {
      if (_status(r) == null || (_status(r) == 'alpa' && r.source == null)) _set(r, 'hadir');
    }
  }

  Future<void> _save() async {
    setState(() => _saving = true);
    try {
      final sheet = await AppConfig.tutor.saveAttendance(widget.scheduleId, Map.of(_changes));
      if (!mounted) return;
      setState(() {
        _sheet = sheet;
        _changes.clear();
      });
      showSnack(context, 'Absen tersimpan');
    } catch (e) {
      if (mounted) showSnack(context, '$e');
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  Future<bool> _confirmDiscard() async {
    if (_changes.isEmpty) return true;
    final ok = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: const Text('Belum disimpan'),
        content: const Text('Perubahan absen belum disimpan. Tetap keluar?'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Batal')),
          TextButton(onPressed: () => Navigator.pop(c, true), child: const Text('Keluar')),
        ],
      ),
    );
    return ok == true;
  }

  @override
  Widget build(BuildContext context) {
    final sheet = _sheet;
    return PopScope(
      canPop: _changes.isEmpty,
      onPopInvokedWithResult: (didPop, _) async {
        if (didPop) return;
        if (await _confirmDiscard() && context.mounted) Navigator.of(context).pop();
      },
      child: Scaffold(
        appBar: AppBar(title: const Text('Absensi')),
        body: sheet == null
            ? Center(
                child: _error != null
                    ? Padding(padding: const EdgeInsets.all(24), child: Text('$_error'))
                    : const CircularProgressIndicator())
            : _body(sheet),
        bottomNavigationBar: sheet == null || sheet.students.isEmpty
            ? null
            : SafeArea(
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
                  child: ElevatedButton(
                    onPressed: _changes.isEmpty || _saving ? null : _save,
                    child: Text(_saving
                        ? 'Menyimpan...'
                        : (_changes.isEmpty
                            ? 'Tidak ada perubahan'
                            : 'Simpan (${_changes.length} perubahan)')),
                  ),
                ),
              ),
      ),
    );
  }

  Widget _body(AttendanceSheet sheet) {
    final s = sheet.schedule;
    final counts = <String, int>{};
    for (final r in sheet.students) {
      final st = _status(r) ?? 'belum';
      counts[st] = (counts[st] ?? 0) + 1;
    }
    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        AppCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(s.courseName, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
              const SizedBox(height: 4),
              Text('${s.group}\n${dayShort(s.date)}, ${shortDate(s.date)} · ${s.time} · ${s.room}',
                  style: const TextStyle(color: AppColors.textMuted, fontSize: 13, height: 1.4)),
              if (s.meetingUrl != null) ...[
                const SizedBox(height: 10),
                OutlinedButton.icon(
                  style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(40)),
                  onPressed: () => openLink(context, s.meetingUrl),
                  icon: const Icon(Icons.videocam_rounded),
                  label: const Text('Buka kelas online'),
                ),
              ],
              if (!s.trackAttendance) ...[
                const SizedBox(height: 8),
                const Text('Jadwal ini tidak wajib absen, tapi kehadiran tetap bisa dicatat.',
                    style: TextStyle(color: AppColors.warning, fontSize: 12.5)),
              ],
              const SizedBox(height: 12),
              Wrap(
                spacing: 6,
                runSpacing: 6,
                children: [
                  for (final k in [...attendanceLabels.keys, 'belum'])
                    if ((counts[k] ?? 0) > 0)
                      StatusChip(
                          label: '${attendanceLabels[k] ?? 'Belum'} ${counts[k]}', color: attendanceColor(k)),
                ],
              ),
            ],
          ),
        ),
        const SizedBox(height: 12),
        if (sheet.students.isEmpty)
          const Padding(
            padding: EdgeInsets.all(32),
            child: Center(child: Text('Belum ada warga belajar aktif di kelas ini')),
          )
        else
          Align(
            alignment: Alignment.centerRight,
            child: TextButton.icon(
              onPressed: _allPresent,
              icon: const Icon(Icons.done_all_rounded),
              label: const Text('Yang belum absen = hadir'),
            ),
          ),
        for (final r in sheet.students) ...[
          _row(r),
          const SizedBox(height: 8),
        ],
      ],
    );
  }

  Widget _row(AttendanceRow r) {
    final status = _status(r);
    final changed = _changes.containsKey(r.studentId);
    return AppCard(
      padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
      color: changed ? AppColors.primaryLight : null,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(r.name, style: const TextStyle(fontWeight: FontWeight.w700)),
                    Text(
                      [
                        'NISN ${r.nisn}',
                        if (r.source == 'app' && r.checkedInAt != null)
                          'absen sendiri ${r.checkedInAt!.hour.toString().padLeft(2, '0')}:${r.checkedInAt!.minute.toString().padLeft(2, '0')}',
                        if (r.faceScore != null) 'wajah cocok ${(r.faceScore! * 100).round()}%',
                      ].join(' · '),
                      style: const TextStyle(color: AppColors.textMuted, fontSize: 12),
                    ),
                  ],
                ),
              ),
            ],
          ),
          if (r.note != null && r.note!.isNotEmpty) ...[
            const SizedBox(height: 4),
            Text('“${r.note}”', style: const TextStyle(fontSize: 12.5, fontStyle: FontStyle.italic)),
          ],
          const SizedBox(height: 8),
          Row(
            children: [
              for (final e in attendanceLabels.entries) ...[
                Expanded(
                  child: _StatusButton(
                    label: e.value,
                    color: attendanceColor(e.key),
                    selected: status == e.key,
                    onTap: () => _set(r, e.key),
                  ),
                ),
                if (e.key != 'alpa') const SizedBox(width: 6),
              ],
            ],
          ),
        ],
      ),
    );
  }
}

class _StatusButton extends StatelessWidget {
  final String label;
  final Color color;
  final bool selected;
  final VoidCallback onTap;

  const _StatusButton(
      {required this.label, required this.color, required this.selected, required this.onTap});

  @override
  Widget build(BuildContext context) {
    return Material(
      color: selected ? color : Colors.white,
      borderRadius: BorderRadius.circular(10),
      child: InkWell(
        borderRadius: BorderRadius.circular(10),
        onTap: onTap,
        child: Container(
          height: 36,
          alignment: Alignment.center,
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(10),
            border: Border.all(color: selected ? color : AppColors.border),
          ),
          child: Text(label,
              style: TextStyle(
                  fontSize: 12.5,
                  fontWeight: FontWeight.w700,
                  color: selected ? Colors.white : AppColors.textMuted)),
        ),
      ),
    );
  }
}
