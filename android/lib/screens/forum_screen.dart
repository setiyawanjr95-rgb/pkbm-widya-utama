import 'package:file_picker/file_picker.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';

import '../core/format.dart';
import '../core/theme.dart';
import '../data/forum_api.dart';
import '../models/forum_models.dart';
import '../widgets/common.dart';

/// "5 menit lalu", "3 jam lalu", lewat seminggu pakai tanggal.
String _ago(DateTime d) {
  final diff = DateTime.now().difference(d);
  if (diff.inMinutes < 1) return 'baru saja';
  if (diff.inMinutes < 60) return '${diff.inMinutes} menit lalu';
  if (diff.inHours < 24) return '${diff.inHours} jam lalu';
  if (diff.inDays < 7) return '${diff.inDays} hari lalu';
  return shortDate(d);
}

Future<PlatformFile?> _pickPhoto() async {
  final res = await FilePicker.platform.pickFiles(type: FileType.image, withData: kIsWeb);
  return res?.files.single;
}

Future<bool> _confirm(BuildContext context, String title, String message) async =>
    await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: Text(title),
        content: Text(message),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, false), child: const Text('Batal')),
          TextButton(onPressed: () => Navigator.pop(c, true), child: const Text('Hapus')),
        ],
      ),
    ) ??
    false;

class _AuthorLine extends StatelessWidget {
  final ForumAuthor author;
  final DateTime time;

  const _AuthorLine(this.author, this.time);

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        CircleAvatar(
          radius: 14,
          backgroundColor: author.isStaff ? AppColors.success.withValues(alpha: .15) : AppColors.primaryLight,
          child: Text(author.name.isEmpty ? '?' : author.name[0].toUpperCase(),
              style: TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w800,
                  color: author.isStaff ? AppColors.success : AppColors.primary)),
        ),
        const SizedBox(width: 8),
        Flexible(
          child: Text(author.name,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13)),
        ),
        if (author.isStaff) ...[
          const SizedBox(width: 6),
          StatusChip(label: author.role == 'admin' ? 'Admin' : 'Tutor', color: AppColors.success),
        ],
        const SizedBox(width: 6),
        Text('· ${_ago(time)}', style: const TextStyle(color: AppColors.textMuted, fontSize: 12)),
      ],
    );
  }
}

class _Photo extends StatelessWidget {
  final String url;

  const _Photo(this.url);

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      onTap: () => Navigator.of(context).push(MaterialPageRoute(
        builder: (_) => Scaffold(
          backgroundColor: Colors.black,
          appBar: AppBar(backgroundColor: Colors.black, foregroundColor: Colors.white),
          body: Center(child: InteractiveViewer(child: Image.network(url))),
        ),
      )),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(12),
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxHeight: 220),
          child: Image.network(url,
              fit: BoxFit.cover,
              width: double.infinity,
              errorBuilder: (_, __, ___) => const SizedBox(
                  height: 60, child: Center(child: Icon(Icons.broken_image_outlined, color: AppColors.textMuted)))),
        ),
      ),
    );
  }
}

// ------------------------------------------------------------------ Pilih mapel

/// Daftar mapel yang punya forum (mapel kelas siswa / mapel yang diampu tutor).
class ForumCoursesScreen extends StatelessWidget {
  const ForumCoursesScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Diskusi')),
      body: Loader<List<ForumCourse>>(
        future: ForumApi.courses(),
        builder: (list) => list.isEmpty
            ? const Center(child: Text('Belum ada mata pelajaran'))
            : ListView.separated(
                padding: const EdgeInsets.all(16),
                itemCount: list.length,
                separatorBuilder: (_, __) => const SizedBox(height: 10),
                itemBuilder: (_, i) {
                  final c = list[i];
                  return AppCard(
                    padding: const EdgeInsets.all(12),
                    onTap: () => Navigator.of(context).push(MaterialPageRoute(
                        builder: (_) => ForumTopicsScreen(courseId: c.id, courseName: c.name))),
                    child: Row(
                      children: [
                        const IconBadge(icon: Icons.forum_rounded, color: AppColors.purple),
                        const SizedBox(width: 12),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(c.name, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14)),
                              const SizedBox(height: 2),
                              Text(
                                  '${c.topicsCount} topik'
                                  '${c.lastActivityAt == null ? '' : ' · aktif ${_ago(c.lastActivityAt!)}'}'
                                  '${c.group.isEmpty ? '' : '\n${c.group}'}',
                                  style: const TextStyle(color: AppColors.textMuted, fontSize: 12)),
                            ],
                          ),
                        ),
                        const Icon(Icons.chevron_right_rounded, color: AppColors.textMuted),
                      ],
                    ),
                  );
                },
              ),
      ),
    );
  }
}

// ------------------------------------------------------------------ Daftar topik

class ForumTopicsScreen extends StatefulWidget {
  final int courseId;
  final String courseName;

  const ForumTopicsScreen({super.key, required this.courseId, required this.courseName});

  @override
  State<ForumTopicsScreen> createState() => _ForumTopicsScreenState();
}

class _ForumTopicsScreenState extends State<ForumTopicsScreen> {
  late Future<List<ForumTopic>> _future = ForumApi.topics(widget.courseId);

  void _reload() {
    final next = ForumApi.topics(widget.courseId);
    setState(() {
      _future = next;
    });
  }

  Future<void> _open(Widget page) async {
    await Navigator.of(context).push(MaterialPageRoute(builder: (_) => page));
    _reload();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text('Diskusi ${widget.courseName}')),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => _open(NewTopicScreen(courseId: widget.courseId, courseName: widget.courseName)),
        icon: const Icon(Icons.add_comment_rounded),
        label: const Text('Topik baru'),
      ),
      body: RefreshIndicator(
        onRefresh: () async => _reload(),
        child: Loader<List<ForumTopic>>(
          future: _future,
          builder: (list) => list.isEmpty
              ? ListView(children: const [
                  Padding(
                    padding: EdgeInsets.all(40),
                    child: Center(
                      child: Text('Belum ada diskusi.\nTanyakan materi yang belum jelas di sini.',
                          textAlign: TextAlign.center),
                    ),
                  ),
                ])
              : ListView.separated(
                  padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
                  itemCount: list.length,
                  separatorBuilder: (_, __) => const SizedBox(height: 10),
                  itemBuilder: (_, i) => _TopicCard(list[i], onTap: () => _open(TopicDetailScreen(topicId: list[i].id))),
                ),
        ),
      ),
    );
  }
}

class _TopicCard extends StatelessWidget {
  final ForumTopic t;
  final VoidCallback onTap;

  const _TopicCard(this.t, {required this.onTap});

  @override
  Widget build(BuildContext context) {
    return AppCard(
      padding: const EdgeInsets.all(14),
      onTap: onTap,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              if (t.pinned) ...[
                Icon(Icons.push_pin_rounded, size: 16, color: AppColors.accent),
                const SizedBox(width: 4),
              ],
              if (t.locked) ...[
                const Icon(Icons.lock_rounded, size: 16, color: AppColors.textMuted),
                const SizedBox(width: 4),
              ],
              Expanded(
                child: Text(t.title,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 15)),
              ),
            ],
          ),
          const SizedBox(height: 4),
          Text(t.body,
              maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(color: AppColors.textMuted)),
          const SizedBox(height: 10),
          Row(
            children: [
              Expanded(child: _AuthorLine(t.author, t.lastActivityAt)),
              const Icon(Icons.chat_bubble_outline_rounded, size: 16, color: AppColors.textMuted),
              const SizedBox(width: 4),
              Text('${t.repliesCount}', style: const TextStyle(color: AppColors.textMuted, fontSize: 12)),
              if (t.answered && !t.author.isStaff) ...[
                const SizedBox(width: 8),
                const Icon(Icons.verified_rounded, size: 18, color: AppColors.success),
              ],
            ],
          ),
        ],
      ),
    );
  }
}

// ------------------------------------------------------------------ Topik baru

class NewTopicScreen extends StatefulWidget {
  final int courseId;
  final String courseName;

  const NewTopicScreen({super.key, required this.courseId, required this.courseName});

  @override
  State<NewTopicScreen> createState() => _NewTopicScreenState();
}

class _NewTopicScreenState extends State<NewTopicScreen> {
  final _title = TextEditingController();
  final _body = TextEditingController();
  PlatformFile? _photo;
  bool _sending = false;

  @override
  void dispose() {
    _title.dispose();
    _body.dispose();
    super.dispose();
  }

  Future<void> _send() async {
    if (_title.text.trim().isEmpty || _body.text.trim().isEmpty) {
      return showSnack(context, 'Judul dan isi wajib diisi');
    }
    setState(() => _sending = true);
    try {
      await ForumApi.createTopic(widget.courseId, _title.text.trim(), _body.text.trim(), photo: _photo);
      if (!mounted) return;
      showSnack(context, 'Topik terkirim');
      Navigator.of(context).pop();
    } catch (e) {
      if (mounted) showSnack(context, '$e');
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text('Topik baru · ${widget.courseName}')),
      body: ListView(
        padding: const EdgeInsets.all(20),
        children: [
          TextField(
            controller: _title,
            maxLength: 150,
            textCapitalization: TextCapitalization.sentences,
            decoration: const InputDecoration(labelText: 'Judul', hintText: 'Contoh: Cara mencari nilai x?'),
          ),
          const SizedBox(height: 8),
          TextField(
            controller: _body,
            minLines: 5,
            maxLines: 12,
            maxLength: 5000,
            textCapitalization: TextCapitalization.sentences,
            decoration: const InputDecoration(
                labelText: 'Isi', hintText: 'Jelaskan pertanyaan atau bahan diskusinya', alignLabelWithHint: true),
          ),
          const SizedBox(height: 8),
          if (_photo != null)
            ListTile(
              contentPadding: EdgeInsets.zero,
              leading: const Icon(Icons.image_rounded),
              title: Text(_photo!.name, maxLines: 1, overflow: TextOverflow.ellipsis),
              trailing: IconButton(
                  icon: const Icon(Icons.close_rounded), onPressed: () => setState(() => _photo = null)),
            )
          else
            OutlinedButton.icon(
              onPressed: () async {
                final p = await _pickPhoto();
                if (p != null) setState(() => _photo = p);
              },
              icon: const Icon(Icons.add_photo_alternate_rounded),
              label: const Text('Lampirkan foto (opsional)'),
            ),
          const SizedBox(height: 20),
          ElevatedButton.icon(
            onPressed: _sending ? null : _send,
            icon: const Icon(Icons.send_rounded),
            label: Text(_sending ? 'Mengirim...' : 'Kirim'),
          ),
        ],
      ),
    );
  }
}

// ------------------------------------------------------------------ Detail topik

class TopicDetailScreen extends StatefulWidget {
  final int topicId;

  const TopicDetailScreen({super.key, required this.topicId});

  @override
  State<TopicDetailScreen> createState() => _TopicDetailScreenState();
}

class _TopicDetailScreenState extends State<TopicDetailScreen> {
  late Future<ForumTopic> _future = ForumApi.topic(widget.topicId);
  final _reply = TextEditingController();
  PlatformFile? _photo;
  bool _sending = false;

  @override
  void dispose() {
    _reply.dispose();
    super.dispose();
  }

  void _reload() {
    final next = ForumApi.topic(widget.topicId);
    setState(() {
      _future = next;
    });
  }

  Future<void> _run(Future<void> Function() action, String done) async {
    try {
      await action();
      if (!mounted) return;
      showSnack(context, done);
      _reload();
    } catch (e) {
      if (mounted) showSnack(context, '$e');
    }
  }

  Future<void> _send() async {
    if (_reply.text.trim().isEmpty) return;
    setState(() => _sending = true);
    try {
      await ForumApi.reply(widget.topicId, _reply.text.trim(), photo: _photo);
      _reply.clear();
      _photo = null;
      if (mounted) FocusScope.of(context).unfocus();
      _reload();
    } catch (e) {
      if (mounted) showSnack(context, '$e');
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  Future<void> _topicMenu(ForumTopic t, String choice) async {
    switch (choice) {
      case 'pin':
        await _run(() => ForumApi.moderate(t.id, pinned: !t.pinned), t.pinned ? 'Sematan dilepas' : 'Topik disematkan');
      case 'lock':
        await _run(() => ForumApi.moderate(t.id, locked: !t.locked), t.locked ? 'Topik dibuka lagi' : 'Topik dikunci');
      case 'delete':
        if (!await _confirm(context, 'Hapus topik?', 'Topik dan semua balasannya akan dihapus.')) return;
        try {
          await ForumApi.deleteTopic(t.id);
          if (!mounted) return;
          showSnack(context, 'Topik dihapus');
          Navigator.of(context).pop();
        } catch (e) {
          if (mounted) showSnack(context, '$e');
        }
    }
  }

  Future<void> _replyMenu(ForumTopic t, ForumReply r, String choice) async {
    switch (choice) {
      case 'answer':
        await _run(() => ForumApi.toggleAnswer(r.id), r.isAnswer ? 'Tanda jawaban dilepas' : 'Ditandai sebagai jawaban');
      case 'delete':
        if (!await _confirm(context, 'Hapus balasan?', 'Balasan ini akan dihapus.')) return;
        await _run(() => ForumApi.deleteReply(r.id), 'Balasan dihapus');
    }
  }

  @override
  Widget build(BuildContext context) {
    return FutureBuilder<ForumTopic>(
      future: _future,
      builder: (context, snap) {
        final t = snap.data;
        return Scaffold(
          appBar: AppBar(
            title: const Text('Diskusi'),
            actions: [
              if (t != null && (t.canModerate || t.canDelete))
                PopupMenuButton<String>(
                  onSelected: (c) => _topicMenu(t, c),
                  itemBuilder: (_) => [
                    if (t.canModerate)
                      PopupMenuItem(value: 'pin', child: Text(t.pinned ? 'Lepas sematan' : 'Sematkan')),
                    if (t.canModerate)
                      PopupMenuItem(value: 'lock', child: Text(t.locked ? 'Buka kunci' : 'Kunci topik')),
                    if (t.canDelete) const PopupMenuItem(value: 'delete', child: Text('Hapus topik')),
                  ],
                ),
            ],
          ),
          body: snap.hasError
              ? Center(child: Padding(padding: const EdgeInsets.all(24), child: Text('${snap.error}')))
              : t == null
                  ? const Center(child: CircularProgressIndicator())
                  : Column(
                      children: [
                        Expanded(
                          child: RefreshIndicator(
                            onRefresh: () async => _reload(),
                            child: ListView(
                              padding: const EdgeInsets.all(16),
                              children: [
                                _topicHeader(t),
                                const SizedBox(height: 16),
                                Text('${t.replies.length} balasan',
                                    style: const TextStyle(fontWeight: FontWeight.w800, color: AppColors.textMuted)),
                                const SizedBox(height: 8),
                                for (final r in t.replies) ...[_replyCard(t, r), const SizedBox(height: 10)],
                              ],
                            ),
                          ),
                        ),
                        _composer(t),
                      ],
                    ),
        );
      },
    );
  }

  Widget _topicHeader(ForumTopic t) => AppCard(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Wrap(spacing: 6, runSpacing: 6, children: [
              StatusChip(label: t.courseName, color: AppColors.primary),
              if (t.pinned) StatusChip(label: 'Disematkan', color: AppColors.accent, icon: Icons.push_pin_rounded),
              if (t.locked) const StatusChip(label: 'Dikunci', color: AppColors.textMuted, icon: Icons.lock_rounded),
            ]),
            const SizedBox(height: 10),
            Text(t.title, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 18)),
            const SizedBox(height: 8),
            _AuthorLine(t.author, t.createdAt),
            const SizedBox(height: 12),
            SelectableText(t.body, style: const TextStyle(height: 1.5)),
            if (t.photoUrl != null) ...[const SizedBox(height: 12), _Photo(t.photoUrl!)],
          ],
        ),
      );

  Widget _replyCard(ForumTopic t, ForumReply r) => Container(
        decoration: r.isAnswer
            ? BoxDecoration(
                border: Border.all(color: AppColors.success, width: 1.5), borderRadius: BorderRadius.circular(18))
            : null,
        child: AppCard(
          padding: const EdgeInsets.fromLTRB(14, 10, 4, 14),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Expanded(child: _AuthorLine(r.author, r.createdAt)),
                  if (t.canModerate || r.canDelete)
                    PopupMenuButton<String>(
                      icon: const Icon(Icons.more_vert_rounded, size: 20, color: AppColors.textMuted),
                      onSelected: (c) => _replyMenu(t, r, c),
                      itemBuilder: (_) => [
                        if (t.canModerate)
                          PopupMenuItem(
                              value: 'answer', child: Text(r.isAnswer ? 'Lepas tanda jawaban' : 'Tandai jawaban tutor')),
                        if (r.canDelete) const PopupMenuItem(value: 'delete', child: Text('Hapus')),
                      ],
                    )
                  else
                    const SizedBox(height: 40),
                ],
              ),
              if (r.isAnswer)
                const Padding(
                  padding: EdgeInsets.only(bottom: 6),
                  child: StatusChip(label: 'Jawaban tutor', color: AppColors.success, icon: Icons.verified_rounded),
                ),
              Padding(
                padding: const EdgeInsets.only(right: 10),
                child: SelectableText(r.body, style: const TextStyle(height: 1.45)),
              ),
              if (r.photoUrl != null)
                Padding(padding: const EdgeInsets.fromLTRB(0, 10, 10, 0), child: _Photo(r.photoUrl!)),
            ],
          ),
        ),
      );

  Widget _composer(ForumTopic t) {
    if (t.locked && !t.canModerate) {
      return const SafeArea(
        top: false,
        child: Padding(
          padding: EdgeInsets.all(16),
          child: Text('Topik ini sudah dikunci tutor, tidak bisa dibalas lagi.',
              textAlign: TextAlign.center, style: TextStyle(color: AppColors.textMuted)),
        ),
      );
    }
    return Material(
      elevation: 8,
      color: Theme.of(context).cardColor,
      child: SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(8, 8, 8, 8),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              if (_photo != null)
                Row(children: [
                  const SizedBox(width: 8),
                  const Icon(Icons.image_rounded, size: 18, color: AppColors.textMuted),
                  const SizedBox(width: 6),
                  Expanded(child: Text(_photo!.name, maxLines: 1, overflow: TextOverflow.ellipsis)),
                  IconButton(
                      icon: const Icon(Icons.close_rounded, size: 18), onPressed: () => setState(() => _photo = null)),
                ]),
              Row(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  IconButton(
                    tooltip: 'Lampirkan foto',
                    icon: const Icon(Icons.add_photo_alternate_rounded, color: AppColors.textMuted),
                    onPressed: () async {
                      final p = await _pickPhoto();
                      if (p != null) setState(() => _photo = p);
                    },
                  ),
                  Expanded(
                    child: TextField(
                      controller: _reply,
                      minLines: 1,
                      maxLines: 5,
                      textCapitalization: TextCapitalization.sentences,
                      decoration: const InputDecoration(hintText: 'Tulis balasan...', isDense: true),
                    ),
                  ),
                  IconButton(
                    tooltip: 'Kirim',
                    icon: _sending
                        ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2))
                        : Icon(Icons.send_rounded, color: AppColors.primary),
                    onPressed: _sending ? null : _send,
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}
