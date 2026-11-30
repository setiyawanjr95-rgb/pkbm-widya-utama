import 'package:file_picker/file_picker.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';

import '../core/format.dart';
import '../core/theme.dart';
import '../data/repository.dart';
import '../models/models.dart';
import '../widgets/common.dart';
import '../widgets/selfie.dart';
import 'rekap_absen_screen.dart';
import 'verifikasi_wajah_screen.dart';

/// Label & warna status absen, dipakai di daftar jadwal dan rekap.
const _statusLabel = {'hadir': 'Hadir', 'izin': 'Izin', 'sakit': 'Sakit', 'alpa': 'Alpa'};
const _statusColor = {
  'hadir': AppColors.success,
  'izin': AppColors.warning,
  'sakit': AppColors.purple,
  'alpa': AppColors.danger,
};

class JadwalScreen extends StatefulWidget {
  const JadwalScreen({super.key});

  @override
  State<JadwalScreen> createState() => _JadwalScreenState();
}

class _JadwalScreenState extends State<JadwalScreen> {
  DateTime _month = DateTime(DateTime.now().year, DateTime.now().month);
  late Future<List<Schedule>> _future = AppConfig.repository.schedules();

  Future<void> _reload() async {
    setState(() {
      _future = AppConfig.repository.schedules();
    });
    await _future;
  }

  bool _checkingIn = false;

  /// Absen hadir: wajah harus sudah disetujui admin, lalu selfie dicocokkan di server.
  Future<void> _checkIn(Schedule s) async {
    if (_checkingIn) return;
    setState(() => _checkingIn = true);
    try {
      final me = await AppConfig.repository.currentStudent();
      if (!mounted) return;
      if (!me.faceApproved) {
        await _needFace(me);
        return;
      }
      final selfie = await takeSelfie();
      if (selfie == null || !mounted) return;
      showSnack(context, 'Mencocokkan wajah...');
      await AppConfig.repository.attend(s.id, 'hadir', selfie: selfie);
      if (!mounted) return;
      showSnack(context, 'Wajah cocok, absen hadir tercatat. Selamat belajar!');
      _reload();
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).hideCurrentSnackBar();
      final retry = await showDialog<bool>(
        context: context,
        builder: (c) => AlertDialog(
          icon: const Icon(Icons.face_retouching_off_rounded, color: AppColors.danger, size: 36),
          title: const Text('Absen belum tercatat'),
          content: Text('$e'),
          actions: [
            TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Tutup')),
            FilledButton(onPressed: () => Navigator.pop(c, true), child: const Text('Coba lagi')),
          ],
        ),
      );
      if (retry == true && mounted) {
        setState(() => _checkingIn = false);
        return _checkIn(s);
      }
    } finally {
      if (mounted) setState(() => _checkingIn = false);
    }
  }

  Future<void> _needFace(Student me) async {
    final pending = me.faceStatus == 'pending';
    final go = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        icon: Icon(pending ? Icons.hourglass_top_rounded : Icons.face_rounded, size: 36),
        title: Text(pending ? 'Menunggu persetujuan admin' : 'Daftarkan wajah dulu'),
        content: Text(pending
            ? 'Foto wajah kamu sedang diperiksa admin. Sementara itu, minta tutor mengisi absen kamu.'
            : me.faceStatus == 'rejected'
                ? 'Foto wajah kamu ditolak (${me.faceNote ?? '-'}). Kirim foto baru supaya bisa absen hadir.'
                : 'Absen hadir wajib verifikasi wajah. Daftarkan wajah kamu sekali, lalu tunggu persetujuan admin.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Tutup')),
          if (!pending)
            FilledButton(onPressed: () => Navigator.pop(c, true), child: const Text('Daftarkan wajah')),
        ],
      ),
    );
    if (go == true && mounted) {
      await Navigator.of(context)
          .push(MaterialPageRoute(builder: (_) => const VerifikasiWajahScreen()));
    }
  }

  Future<void> _leave(Schedule s) async {
    final sent = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (_) => _LeaveSheet(schedule: s),
    );
    if (sent == true && mounted) {
      showSnack(context, 'Pengajuan izin/sakit terkirim');
      _reload();
    }
  }

  void _openRecap() => Navigator.of(context)
      .push(MaterialPageRoute(builder: (_) => const RekapAbsenScreen()));

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Jadwal & Absen'),
        actions: [
          IconButton(
            tooltip: 'Rekap semester',
            icon: const Icon(Icons.bar_chart_rounded),
            onPressed: _openRecap,
          ),
        ],
      ),
      body: Loader<List<Schedule>>(
        future: _future,
        builder: (all) {
          final today = all.where((s) => s.isToday).toList();
          final list = all
              .where((s) => s.date.year == _month.year && s.date.month == _month.month)
              .toList();
          return RefreshIndicator(
            onRefresh: _reload,
            child: ListView(
              padding: const EdgeInsets.all(16),
              children: [
                if (today.isNotEmpty) ...[
                  const Text('Hari ini',
                      style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
                  const SizedBox(height: 8),
                  for (final s in today) ...[
                    _TodayCard(
                        schedule: s, onCheckIn: () => _checkIn(s), onLeave: () => _leave(s)),
                    const SizedBox(height: 12),
                  ],
                  const SizedBox(height: 8),
                ],
                AppCard(
                  padding: const EdgeInsets.symmetric(vertical: 4),
                  child: Row(
                    children: [
                      IconButton(
                        icon: const Icon(Icons.chevron_left_rounded),
                        onPressed: () => setState(
                            () => _month = DateTime(_month.year, _month.month - 1)),
                      ),
                      Expanded(
                        child: Text(monthYear(_month),
                            textAlign: TextAlign.center,
                            style: const TextStyle(fontWeight: FontWeight.w700)),
                      ),
                      IconButton(
                        icon: const Icon(Icons.chevron_right_rounded),
                        onPressed: () => setState(
                            () => _month = DateTime(_month.year, _month.month + 1)),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 12),
                _RecapCard(list: list),
                const SizedBox(height: 8),
                OutlinedButton.icon(
                  onPressed: _openRecap,
                  icon: const Icon(Icons.bar_chart_rounded),
                  label: const Text('Rekap semester per mapel'),
                ),
                const SizedBox(height: 16),
                if (list.isEmpty)
                  const Padding(
                    padding: EdgeInsets.all(32),
                    child: Center(child: Text('Tidak ada jadwal di bulan ini')),
                  ),
                for (final s in list) ...[
                  _ScheduleRow(
                      schedule: s, onCheckIn: () => _checkIn(s), onLeave: () => _leave(s)),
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

/// Kartu besar untuk jadwal hari ini: status, tombol hadir, izin/sakit, gabung kelas online.
class _TodayCard extends StatelessWidget {
  final Schedule schedule;
  final VoidCallback onCheckIn;
  final VoidCallback onLeave;

  const _TodayCard({required this.schedule, required this.onCheckIn, required this.onLeave});

  @override
  Widget build(BuildContext context) {
    final s = schedule;
    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              StatusChip(
                  label: s.time, color: AppColors.primaryDark, icon: Icons.schedule_rounded),
              const Spacer(),
              _AttendanceChip(schedule: s),
            ],
          ),
          const SizedBox(height: 10),
          Text(s.courseName, style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w800)),
          const SizedBox(height: 2),
          Text('${s.tutor} · ${s.room}',
              style: const TextStyle(color: AppColors.textMuted, fontSize: 12.5)),
          if (s.checkedInAt != null) ...[
            const SizedBox(height: 4),
            Text('Absen tercatat ${_hm(s.checkedInAt!)}',
                style: const TextStyle(color: AppColors.textMuted, fontSize: 12.5)),
          ],
          if (s.trackAttendance && s.attendanceStatus == null && !s.canCheckIn) ...[
            const SizedBox(height: 6),
            const Text('Tombol hadir aktif 15 menit sebelum jadwal mulai.',
                style: TextStyle(color: AppColors.textMuted, fontSize: 12.5)),
          ],
          if (s.canCheckIn) ...[
            const SizedBox(height: 14),
            SizedBox(
              width: double.infinity,
              child: FilledButton.icon(
                onPressed: onCheckIn,
                icon: const Icon(Icons.check_circle_rounded),
                label: const Text('Hadir sekarang (selfie)'),
              ),
            ),
          ],
          if (s.canRequestLeave || (s.meetingUrl != null && s.attendanceStatus != 'alpa')) ...[
            const SizedBox(height: 10),
            Row(
              children: [
                if (s.canRequestLeave)
                  Expanded(
                    child: OutlinedButton.icon(
                      onPressed: onLeave,
                      icon: const Icon(Icons.edit_note_rounded),
                      label: const Text('Izin / Sakit'),
                    ),
                  ),
                if (s.canRequestLeave && s.meetingUrl != null) const SizedBox(width: 10),
                if (s.meetingUrl != null && s.attendanceStatus != 'alpa')
                  Expanded(
                    child: OutlinedButton.icon(
                      onPressed: () => openLink(context, s.meetingUrl),
                      icon: const Icon(Icons.videocam_rounded),
                      label: const Text('Gabung kelas'),
                    ),
                  ),
              ],
            ),
          ],
        ],
      ),
    );
  }
}

/// Rekap kehadiran bulan yang dipilih, dihitung dari jadwal yang sudah punya status.
class _RecapCard extends StatelessWidget {
  final List<Schedule> list;

  const _RecapCard({required this.list});

  @override
  Widget build(BuildContext context) {
    final counts = <String, int>{};
    for (final s in list) {
      if (s.attendanceStatus != null) {
        counts[s.attendanceStatus!] = (counts[s.attendanceStatus!] ?? 0) + 1;
      }
    }
    final total = counts.values.fold(0, (a, b) => a + b);
    final hadir = counts['hadir'] ?? 0;
    final pct = total == 0 ? 0.0 : hadir / total;
    return AppCard(
      child: Row(
        children: [
          SizedBox(
            width: 60,
            height: 60,
            child: Stack(
              fit: StackFit.expand,
              children: [
                CircularProgressIndicator(
                  value: total == 0 ? 0 : pct,
                  strokeWidth: 6,
                  backgroundColor: AppColors.border,
                  color: AppColors.success,
                ),
                Center(
                  child: Text(total == 0 ? '-' : '${(pct * 100).round()}%',
                      style: const TextStyle(fontWeight: FontWeight.w800)),
                ),
              ],
            ),
          ),
          const SizedBox(width: 16),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text('Kehadiran bulan ini',
                    style: TextStyle(fontWeight: FontWeight.w700)),
                const SizedBox(height: 2),
                Text(total == 0 ? 'Belum ada absen' : '$hadir dari $total pertemuan hadir',
                    style: const TextStyle(color: AppColors.textMuted, fontSize: 12.5)),
                const SizedBox(height: 8),
                Wrap(
                  spacing: 12,
                  runSpacing: 4,
                  children: [
                    for (final k in _statusLabel.keys)
                      Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Container(
                            width: 8,
                            height: 8,
                            decoration:
                                BoxDecoration(color: _statusColor[k], shape: BoxShape.circle),
                          ),
                          const SizedBox(width: 4),
                          Text('${_statusLabel[k]} ${counts[k] ?? 0}',
                              style: const TextStyle(fontSize: 12)),
                        ],
                      ),
                  ],
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _ScheduleRow extends StatelessWidget {
  final Schedule schedule;
  final VoidCallback onCheckIn;
  final VoidCallback onLeave;

  const _ScheduleRow({required this.schedule, required this.onCheckIn, required this.onLeave});

  @override
  Widget build(BuildContext context) {
    final s = schedule;
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        SizedBox(
          width: 48,
          child: Column(
            children: [
              Text(dayShort(s.date),
                  style: const TextStyle(color: AppColors.textMuted, fontSize: 12)),
              Text('${s.date.day}',
                  style: TextStyle(
                      fontSize: 22,
                      fontWeight: FontWeight.w800,
                      color: s.isToday ? AppColors.primary : null)),
            ],
          ),
        ),
        const SizedBox(width: 8),
        Expanded(
          child: AppCard(
            padding: const EdgeInsets.all(12),
            onTap: s.canRequestLeave ? onLeave : null,
            child: Row(
              children: [
                Container(
                  width: 4,
                  height: 48,
                  decoration: BoxDecoration(
                    color: _statusColor[s.attendanceStatus] ?? AppColors.primary,
                    borderRadius: BorderRadius.circular(4),
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(s.courseName, style: const TextStyle(fontWeight: FontWeight.w700)),
                      const SizedBox(height: 2),
                      Text('${s.time} · ${s.room}',
                          style: const TextStyle(color: AppColors.textMuted, fontSize: 12)),
                      Text(s.tutor,
                          style: const TextStyle(color: AppColors.textMuted, fontSize: 12)),
                    ],
                  ),
                ),
                if (s.canCheckIn)
                  FilledButton(onPressed: onCheckIn, child: const Text('Hadir'))
                else
                  _AttendanceChip(schedule: s),
              ],
            ),
          ),
        ),
      ],
    );
  }
}

class _AttendanceChip extends StatelessWidget {
  final Schedule schedule;

  const _AttendanceChip({required this.schedule});

  @override
  Widget build(BuildContext context) {
    final status = schedule.attendanceStatus;
    if (!schedule.trackAttendance) {
      return const StatusChip(label: 'Tanpa absen', color: AppColors.textMuted);
    }
    if (status == null) {
      return const StatusChip(label: 'Belum absen', color: AppColors.textMuted);
    }
    return StatusChip(
        label: _statusLabel[status] ?? status, color: _statusColor[status] ?? AppColors.primary);
  }
}

/// Form izin/sakit: alasan wajib, foto/PDF surat opsional.
class _LeaveSheet extends StatefulWidget {
  final Schedule schedule;

  const _LeaveSheet({required this.schedule});

  @override
  State<_LeaveSheet> createState() => _LeaveSheetState();
}

class _LeaveSheetState extends State<_LeaveSheet> {
  String _status = 'izin';
  final _note = TextEditingController();
  PlatformFile? _proof;
  bool _sending = false;

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  Future<void> _pick() async {
    final res = await FilePicker.platform.pickFiles(
      withData: kIsWeb, // di web file dibaca langsung, tidak ada path
      type: FileType.custom,
      allowedExtensions: ['jpg', 'jpeg', 'png', 'pdf'],
    );
    if (res != null && res.files.isNotEmpty) setState(() => _proof = res.files.first);
  }

  Future<void> _send() async {
    if (_note.text.trim().isEmpty) {
      showSnack(context, 'Tulis alasan izin/sakit dulu');
      return;
    }
    setState(() => _sending = true);
    try {
      await AppConfig.repository.attend(widget.schedule.id, _status,
          note: _note.text, proof: _proof);
      if (mounted) Navigator.pop(context, true);
    } catch (e) {
      if (mounted) {
        setState(() => _sending = false);
        showSnack(context, '$e');
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final s = widget.schedule;
    return Padding(
      padding: EdgeInsets.fromLTRB(20, 0, 20, 20 + MediaQuery.of(context).viewInsets.bottom),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text('Ajukan izin / sakit',
              style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
          const SizedBox(height: 4),
          Text('${s.courseName} · ${shortDate(s.date)} · ${s.time}',
              style: const TextStyle(color: AppColors.textMuted)),
          const SizedBox(height: 16),
          SegmentedButton<String>(
            segments: const [
              ButtonSegment(value: 'izin', label: Text('Izin'), icon: Icon(Icons.event_busy)),
              ButtonSegment(value: 'sakit', label: Text('Sakit'), icon: Icon(Icons.sick_outlined)),
            ],
            selected: {_status},
            onSelectionChanged: (v) => setState(() => _status = v.first),
          ),
          const SizedBox(height: 16),
          TextField(
            controller: _note,
            maxLines: 3,
            maxLength: 500,
            decoration: const InputDecoration(
              labelText: 'Alasan',
              hintText: 'Contoh: demam sejak semalam',
              border: OutlineInputBorder(),
            ),
          ),
          const SizedBox(height: 8),
          if (_proof != null)
            FileTile(
              name: _proof!.name,
              size: '${(_proof!.size / 1024).round()} KB',
              trailing: IconButton(
                icon: const Icon(Icons.close_rounded),
                onPressed: () => setState(() => _proof = null),
              ),
            )
          else
            OutlinedButton.icon(
              onPressed: _pick,
              icon: const Icon(Icons.attach_file_rounded),
              label: const Text('Lampirkan surat (opsional)'),
            ),
          const SizedBox(height: 16),
          SizedBox(
            width: double.infinity,
            child: FilledButton(
              onPressed: _sending ? null : _send,
              child: _sending
                  ? const SizedBox(
                      width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2))
                  : const Text('Kirim'),
            ),
          ),
        ],
      ),
    );
  }
}

String _hm(DateTime d) =>
    '${d.hour.toString().padLeft(2, '0')}.${d.minute.toString().padLeft(2, '0')}';
