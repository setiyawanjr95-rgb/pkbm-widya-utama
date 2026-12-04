import 'package:flutter/material.dart';

import '../../core/format.dart';
import '../../core/theme.dart';
import '../../data/repository.dart';
import '../../models/tutor_models.dart';
import '../../widgets/common.dart';
import 'tutor_forms.dart';

/// Tab Info: pengumuman yang dibuat tutor (admin: semua), plus tombol kirim baru.
class PengumumanTutorScreen extends StatefulWidget {
  const PengumumanTutorScreen({super.key});

  @override
  State<PengumumanTutorScreen> createState() => _PengumumanTutorScreenState();
}

class _PengumumanTutorScreenState extends State<PengumumanTutorScreen> {
  late Future<List<TutorAnnouncement>> _future = AppConfig.tutor.announcements();

  Future<void> _reload() async {
    final f = AppConfig.tutor.announcements();
    setState(() {
      _future = f;
    });
    await f;
  }

  Future<void> _create() async {
    final sent = await Navigator.of(context)
        .push<bool>(MaterialPageRoute(builder: (_) => const PengumumanFormScreen()));
    if (sent == true && mounted) _reload();
  }

  Future<void> _delete(TutorAnnouncement a) async {
    if (!await confirmDelete(context, 'pengumuman') || !mounted) return;
    try {
      await AppConfig.tutor.deleteAnnouncement(a.id);
      if (mounted) _reload();
    } catch (e) {
      if (mounted) showSnack(context, '$e');
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Pengumuman'), automaticallyImplyLeading: false),
      floatingActionButton: FloatingActionButton.extended(
        backgroundColor: AppColors.accent,
        foregroundColor: Colors.white,
        onPressed: _create,
        icon: const Icon(Icons.campaign_rounded),
        label: const Text('Kirim'),
      ),
      body: Loader<List<TutorAnnouncement>>(
        future: _future,
        builder: (list) => RefreshIndicator(
          onRefresh: _reload,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
            children: [
              if (list.isEmpty)
                const Padding(
                  padding: EdgeInsets.all(32),
                  child: Center(
                    child: Text(
                        'Belum ada pengumuman.\nPengumuman yang kamu kirim langsung masuk '
                        'notifikasi warga belajar di kelas tujuan.',
                        textAlign: TextAlign.center),
                  ),
                ),
              for (final a in list) ...[
                AppCard(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Expanded(
                            child: Text(a.title,
                                style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 15)),
                          ),
                          if (a.canDelete)
                            IconButton(
                              tooltip: 'Hapus',
                              visualDensity: VisualDensity.compact,
                              onPressed: () => _delete(a),
                              icon: const Icon(Icons.delete_outline_rounded, color: AppColors.textMuted),
                            ),
                        ],
                      ),
                      const SizedBox(height: 4),
                      Text(a.body, style: const TextStyle(height: 1.4)),
                      const SizedBox(height: 10),
                      Wrap(
                        spacing: 6,
                        runSpacing: 6,
                        crossAxisAlignment: WrapCrossAlignment.center,
                        children: [
                          StatusChip(label: a.target, color: AppColors.primary, icon: Icons.groups_rounded),
                          Text('${a.author} · ${dateTime(a.date)}',
                              style: const TextStyle(color: AppColors.textMuted, fontSize: 12)),
                        ],
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 10),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

class PengumumanFormScreen extends StatefulWidget {
  const PengumumanFormScreen({super.key});

  @override
  State<PengumumanFormScreen> createState() => _PengumumanFormScreenState();
}

class _PengumumanFormScreenState extends State<PengumumanFormScreen> {
  final _title = TextEditingController();
  final _body = TextEditingController();
  final _data = Future.wait([AppConfig.tutor.me(), AppConfig.tutor.courses()]);
  int? _courseId; // null = semua warga belajar (khusus admin)
  bool _saving = false;

  Future<void> _send(bool isAdmin) async {
    if (_title.text.trim().isEmpty || _body.text.trim().isEmpty) {
      return showSnack(context, 'Judul dan isi pengumuman wajib diisi');
    }
    if (_courseId == null && !isAdmin) return showSnack(context, 'Pilih kelas tujuan');
    setState(() => _saving = true);
    try {
      await AppConfig.tutor.createAnnouncement(_title.text.trim(), _body.text.trim(), _courseId);
      if (!mounted) return;
      showSnack(context, 'Pengumuman terkirim');
      Navigator.of(context).pop(true);
    } catch (e) {
      if (mounted) showSnack(context, '$e');
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Kirim Pengumuman')),
      body: Loader<List<dynamic>>(
        future: _data,
        builder: (data) {
          final me = data[0] as TutorProfile;
          final courses = (data[1] as List<TutorCourse>).where((c) => !c.finished).toList();
          return ListView(
            padding: const EdgeInsets.all(16),
            children: [
              const Text('Untuk', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13.5)),
              const SizedBox(height: 6),
              DropdownButtonFormField<int?>(
                initialValue: _courseId,
                isExpanded: true,
                hint: const Text('Pilih kelas'),
                items: [
                  if (me.isAdmin)
                    const DropdownMenuItem<int?>(value: null, child: Text('Semua warga belajar')),
                  for (final c in courses)
                    DropdownMenuItem<int?>(value: c.id, child: Text('${c.name} · ${c.group}')),
                ],
                onChanged: (v) => setState(() => _courseId = v),
              ),
              const SizedBox(height: 4),
              const Text('Dikirim ke semua warga belajar aktif di kelas mapel tersebut.',
                  style: TextStyle(color: AppColors.textMuted, fontSize: 12)),
              const SizedBox(height: 14),
              TextField(
                controller: _title,
                decoration: const InputDecoration(labelText: 'Judul'),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: _body,
                minLines: 5,
                maxLines: 10,
                decoration: const InputDecoration(labelText: 'Isi pengumuman', alignLabelWithHint: true),
              ),
              const SizedBox(height: 24),
              ElevatedButton.icon(
                onPressed: _saving ? null : () => _send(me.isAdmin),
                icon: const Icon(Icons.send_rounded),
                label: Text(_saving ? 'Mengirim...' : 'Kirim'),
              ),
            ],
          );
        },
      ),
    );
  }
}
