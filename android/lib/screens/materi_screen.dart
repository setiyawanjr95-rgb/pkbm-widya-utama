import 'package:flutter/material.dart';

import '../core/format.dart';
import '../core/theme.dart';
import '../data/repository.dart';
import '../models/models.dart';
import '../widgets/common.dart';
import 'forum_screen.dart';
import 'h5p_screen.dart';
import 'kuis_screen.dart';
import 'tugas_screen.dart';

class MateriScreen extends StatefulWidget {
  final Course course;

  const MateriScreen({super.key, required this.course});

  @override
  State<MateriScreen> createState() => _MateriScreenState();
}

class _MateriScreenState extends State<MateriScreen> {
  int _tab = 0;
  late Future<List<dynamic>> _future = _load();

  Future<List<dynamic>> _load() => Future.wait([
        AppConfig.repository.materials(widget.course.id),
        AppConfig.repository.assignments(),
      ]);

  /// Setelah materi dibuka/dikerjakan: muat ulang supaya centang & gembok ikut berubah.
  void _reload() {
    final next = _load();
    setState(() {
      _future = next;
    });
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(widget.course.name),
        actions: [
          IconButton(
            tooltip: 'Diskusi',
            icon: const Icon(Icons.forum_rounded),
            onPressed: () => Navigator.of(context).push(MaterialPageRoute(
                builder: (_) => ForumTopicsScreen(courseId: widget.course.id, courseName: widget.course.name))),
          ),
        ],
      ),
      body: Loader<List<dynamic>>(
        future: _future,
        builder: (data) {
          final materials = data[0] as List<LearningMaterial>;
          final tasks = (data[1] as List<Assignment>)
              .where((t) => t.courseId == widget.course.id)
              .toList();
          final List<Widget> items;
          if (_tab == 0) {
            items = materials
                .where((m) => m.type != ContentType.quiz && m.type != ContentType.assignment)
                .map((m) => _MaterialTile(m, onReturn: _reload))
                .toList();
          } else if (_tab == 1) {
            items = tasks
                .map((t) => _Tile(
                      icon: Icons.assignment_rounded,
                      color: AppColors.warning,
                      title: t.title,
                      subtitle: 'Kumpulkan sebelum ${shortDate(t.deadline)}',
                      onTap: () => Navigator.of(context).push(MaterialPageRoute(
                          builder: (_) => TugasDetailScreen(assignment: t))),
                    ))
                .toList();
          } else {
            items = materials
                .where((m) => m.type == ContentType.quiz)
                .map((m) => _MaterialTile(m, onReturn: _reload))
                .toList();
          }
          return ListView(
            padding: const EdgeInsets.all(16),
            children: [
              SegmentTabs(
                tabs: const ['Materi', 'Tugas', 'Kuis'],
                index: _tab,
                onChanged: (i) => setState(() => _tab = i),
              ),
              const SizedBox(height: 16),
              if (items.isEmpty)
                const Padding(
                  padding: EdgeInsets.all(32),
                  child: Center(child: Text('Belum ada konten')),
                ),
              for (final w in items) ...[w, const SizedBox(height: 10)],
            ],
          );
        },
      ),
    );
  }
}

class _MaterialTile extends StatelessWidget {
  final LearningMaterial m;
  final VoidCallback onReturn;

  const _MaterialTile(this.m, {required this.onReturn});

  @override
  Widget build(BuildContext context) {
    final (icon, color) = switch (m.type) {
      ContentType.pdf => (Icons.description_rounded, AppColors.primary),
      ContentType.video => (Icons.play_circle_fill_rounded, AppColors.success),
      ContentType.quiz => (Icons.quiz_rounded, AppColors.purple),
      ContentType.h5p => (Icons.touch_app_rounded, AppColors.accent),
      ContentType.assignment => (Icons.assignment_rounded, AppColors.warning),
    };
    return _Tile(
      icon: m.locked ? Icons.lock_rounded : icon,
      color: m.locked ? AppColors.textMuted : color,
      title: m.title,
      subtitle: m.locked
          ? (m.lockReason ?? 'Terkunci')
          : (m.minScore != null ? '${m.meta} · minimal ${m.minScore}' : m.meta),
      done: m.done,
      locked: m.locked,
      onTap: () async {
        if (m.locked) return showSnack(context, m.lockReason ?? 'Materi ini masih terkunci');
        await Navigator.of(context).push(MaterialPageRoute(
          builder: (_) => switch (m.type) {
            ContentType.quiz => KuisScreen(material: m),
            ContentType.h5p when m.h5pUrl != null => H5pScreen(material: m),
            _ => DetailMateriScreen(material: m),
          },
        ));
        onReturn();
      },
    );
  }
}

class _Tile extends StatelessWidget {
  final IconData icon;
  final Color color;
  final String title;
  final String subtitle;
  final bool done;
  final bool locked;
  final VoidCallback onTap;

  const _Tile({
    required this.icon,
    required this.color,
    required this.title,
    required this.subtitle,
    this.done = false,
    this.locked = false,
    required this.onTap,
  });

  @override
  Widget build(BuildContext context) {
    return AppCard(
      padding: const EdgeInsets.all(12),
      onTap: onTap,
      child: Row(
        children: [
          IconBadge(icon: icon, color: color),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(title, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14)),
                const SizedBox(height: 2),
                Text(subtitle,
                    style: const TextStyle(color: AppColors.textMuted, fontSize: 12)),
              ],
            ),
          ),
          done
              ? const Icon(Icons.check_circle_rounded, color: AppColors.success)
              : locked
                  ? const Icon(Icons.lock_outline_rounded, color: AppColors.textMuted)
                  : const Icon(Icons.chevron_right_rounded, color: AppColors.textMuted),
        ],
      ),
    );
  }
}

class DetailMateriScreen extends StatefulWidget {
  final LearningMaterial material;

  const DetailMateriScreen({super.key, required this.material});

  @override
  State<DetailMateriScreen> createState() => _DetailMateriScreenState();
}

class _DetailMateriScreenState extends State<DetailMateriScreen> {
  LearningMaterial get material => widget.material;
  late bool _done = material.done;
  bool _saving = false;

  /// PDF/video dihitung selesai setelah warga belajar menandai sendiri (bukan sekadar dibuka).
  Future<void> _markDone() async {
    setState(() => _saving = true);
    try {
      await AppConfig.repository.completeMaterial(material.id);
      if (!mounted) return;
      setState(() => _done = true);
      showSnack(context, 'Materi ditandai selesai');
    } catch (e) {
      if (mounted) showSnack(context, '$e');
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final isVideo = material.type == ContentType.video;
    return Scaffold(
      appBar: AppBar(title: const Text('Detail Materi')),
      body: ListView(
        padding: const EdgeInsets.all(20),
        children: [
          if (isVideo)
            AspectRatio(
              aspectRatio: 16 / 9,
              child: Container(
                decoration: BoxDecoration(
                  color: AppColors.primaryDark,
                  borderRadius: BorderRadius.circular(16),
                ),
                child: const Icon(Icons.play_circle_fill_rounded,
                    color: Colors.white, size: 64),
              ),
            ),
          if (isVideo) const SizedBox(height: 16),
          Text(material.title,
              style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800)),
          const SizedBox(height: 6),
          Row(
            children: [
              Icon(isVideo ? Icons.videocam_rounded : Icons.description_rounded,
                  size: 16, color: AppColors.textMuted),
              const SizedBox(width: 6),
              Text(material.meta,
                  style: const TextStyle(color: AppColors.textMuted, fontSize: 13)),
            ],
          ),
          const SizedBox(height: 18),
          if (material.url != null)
            ElevatedButton.icon(
              onPressed: () => openLink(context, material.url),
              icon: Icon(isVideo ? Icons.play_arrow_rounded : Icons.download_rounded),
              label: Text(isVideo ? 'Putar Video' : 'Unduh'),
            ),
          if (material.h5pUrl != null) ...[
            const SizedBox(height: 10),
            OutlinedButton.icon(
              onPressed: () => Navigator.of(context).push(
                  MaterialPageRoute(builder: (_) => H5pScreen(material: material))),
              icon: const Icon(Icons.touch_app_rounded),
              label: const Text('Latihan interaktif'),
            ),
          ],
          const SizedBox(height: 10),
          if (!material.completesByScore)
            _done
                ? const Align(
                    alignment: Alignment.centerLeft,
                    child: StatusChip(
                        label: 'Sudah selesai', color: AppColors.success, icon: Icons.check_circle_rounded))
                : OutlinedButton.icon(
                    onPressed: _saving ? null : _markDone,
                    icon: const Icon(Icons.check_rounded),
                    label: Text(_saving ? 'Menyimpan...' : 'Tandai selesai'),
                  ),
          const SizedBox(height: 24),
          const Text('Deskripsi',
              style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
          const SizedBox(height: 8),
          Text(material.description,
              style: const TextStyle(color: AppColors.textMuted, height: 1.5)),
          if (material.attachmentName != null) ...[
            const SizedBox(height: 24),
            const Text('Lampiran',
                style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
            const SizedBox(height: 8),
            FileTile(
              name: material.attachmentName!,
              size: material.attachmentSize ?? '',
              onTap: () => openLink(context, material.url),
            ),
          ],
        ],
      ),
    );
  }
}
