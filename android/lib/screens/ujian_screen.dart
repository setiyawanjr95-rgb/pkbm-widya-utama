import 'dart:async';

import 'package:flutter/material.dart';

import '../core/format.dart';
import '../core/theme.dart';
import '../data/repository.dart';
import '../models/exam_models.dart';
import '../widgets/common.dart';
import '../widgets/selfie.dart';

String _hm(DateTime d) => '${d.hour.toString().padLeft(2, '0')}:${d.minute.toString().padLeft(2, '0')}';

String _window(ExamInfo e) => e.opensAt.year == e.closesAt.year &&
        e.opensAt.month == e.closesAt.month &&
        e.opensAt.day == e.closesAt.day
    ? '${shortDate(e.opensAt)}, ${_hm(e.opensAt)} - ${_hm(e.closesAt)}'
    : '${dateTime(e.opensAt)} - ${dateTime(e.closesAt)}';

/// Daftar ujian berwaktu (CBT) dari semua mapel warga belajar.
class UjianListScreen extends StatefulWidget {
  const UjianListScreen({super.key});

  @override
  State<UjianListScreen> createState() => _UjianListScreenState();
}

class _UjianListScreenState extends State<UjianListScreen> {
  late Future<List<ExamInfo>> _future = AppConfig.repository.exams();
  bool _busy = false;

  void _reload() => setState(() {
        _future = AppConfig.repository.exams();
      });

  Future<void> _open(ExamInfo e) async {
    if (_busy) return;
    final nav = Navigator.of(context);
    try {
      if (e.ongoingAttemptId != null) {
        setState(() => _busy = true);
        final s = await AppConfig.repository.examAttempt(e.ongoingAttemptId!);
        await nav.push(MaterialPageRoute(builder: (_) => UjianKerjaScreen(session: s)));
      } else if (e.canStart) {
        if (!await _confirmStart(e) || !mounted) return;
        final selfie = e.requireFace ? await takeSelfie() : null;
        if (e.requireFace && selfie == null) return;
        setState(() => _busy = true);
        final s = await AppConfig.repository.startExam(e.id, selfie: selfie);
        await nav.push(MaterialPageRoute(
            builder: (_) => s.finished ? UjianHasilScreen(result: s.result!) : UjianKerjaScreen(session: s)));
      } else if (e.canReview && e.lastAttemptId != null) {
        await nav.push(MaterialPageRoute(builder: (_) => UjianReviewScreen(attemptId: e.lastAttemptId!)));
      } else {
        showSnack(
            context,
            switch (e.status) {
              'dibuka' when e.materialsRemaining > 0 =>
                'Selesaikan dulu ${e.materialsRemaining} materi ${e.courseName} sebelum mulai ujian',
              'akan_datang' => 'Ujian dibuka ${dateTime(e.opensAt)}',
              'ditutup' => 'Ujian sudah ditutup',
              _ when e.waitingGrading => 'Jawaban esai kamu sedang dinilai tutor',
              _ => 'Ujian sudah kamu kerjakan',
            });
        return;
      }
    } catch (err) {
      if (mounted) showSnack(context, '$err');
    } finally {
      if (mounted) setState(() => _busy = false);
    }
    _reload();
  }

  Future<bool> _confirmStart(ExamInfo e) async =>
      await showDialog<bool>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: Text(e.title),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (e.description.isNotEmpty) ...[Text(e.description), const SizedBox(height: 12)],
              _info(Icons.timer_outlined,
                  'Waktu ${e.durationMinutes} menit, mulai dihitung saat kamu tekan Mulai'),
              _info(Icons.help_outline_rounded, '${e.questionCount} soal'),
              _info(Icons.repeat_rounded,
                  'Kesempatan ${e.maxAttempts - e.attemptsUsed} dari ${e.maxAttempts} kali'),
              _info(Icons.cloud_done_outlined,
                  'Jawaban tersimpan otomatis. Waktu habis = dikumpulkan otomatis'),
              if (e.requireFace) _info(Icons.face_retouching_natural, 'Wajib selfie verifikasi wajah'),
            ],
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Batal')),
            ElevatedButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Mulai')),
          ],
        ),
      ) ??
      false;

  static Widget _info(IconData icon, String text) => Padding(
        padding: const EdgeInsets.only(bottom: 8),
        child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Icon(icon, size: 18, color: AppColors.textMuted),
          const SizedBox(width: 8),
          Expanded(child: Text(text, style: const TextStyle(fontSize: 13.5))),
        ]),
      );

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Ujian')),
      body: Stack(
        children: [
          Loader<List<ExamInfo>>(
            future: _future,
            builder: (list) => RefreshIndicator(
              onRefresh: () async => _reload(),
              child: list.isEmpty
                  ? ListView(children: const [
                      SizedBox(height: 120),
                      Center(child: Text('Belum ada ujian', style: TextStyle(color: AppColors.textMuted))),
                    ])
                  : ListView.separated(
                      padding: const EdgeInsets.all(16),
                      itemCount: list.length,
                      separatorBuilder: (_, __) => const SizedBox(height: 10),
                      itemBuilder: (_, i) => _card(list[i]),
                    ),
            ),
          ),
          if (_busy)
            const ColoredBox(color: Color(0x33000000), child: Center(child: CircularProgressIndicator())),
        ],
      ),
    );
  }

  Widget _card(ExamInfo e) {
    final (label, color, icon) = switch (e.status) {
      'dikerjakan' => ('Sedang dikerjakan', AppColors.accent, Icons.edit_rounded),
      'dibuka' => ('Bisa dikerjakan', AppColors.success, Icons.play_arrow_rounded),
      'akan_datang' => ('Belum dibuka', AppColors.textMuted, Icons.schedule_rounded),
      'selesai' => (
          e.waitingGrading ? 'Menunggu dinilai' : 'Selesai',
          e.waitingGrading ? AppColors.warning : AppColors.primary,
          Icons.check_circle_rounded
        ),
      _ => ('Ditutup', AppColors.danger, Icons.lock_rounded),
    };
    return AppCard(
      onTap: () => _open(e),
      child: Row(
        children: [
          IconBadge(icon: Icons.timer_rounded, color: color),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(e.title, style: const TextStyle(fontWeight: FontWeight.w700)),
                const SizedBox(height: 2),
                Text('${e.courseName} · ${e.durationMinutes} menit · ${e.questionCount} soal',
                    style: const TextStyle(color: AppColors.textMuted, fontSize: 12)),
                Text(_window(e), style: const TextStyle(color: AppColors.textMuted, fontSize: 12)),
                const SizedBox(height: 8),
                Wrap(spacing: 6, runSpacing: 6, children: [
                  StatusChip(label: label, color: color, icon: icon),
                  if (e.canReview) const StatusChip(label: 'Lihat pembahasan', color: AppColors.purple),
                  if (e.status == 'dibuka' && e.materialsRemaining > 0)
                    StatusChip(
                        label: '${e.materialsRemaining} materi belum selesai',
                        color: AppColors.warning,
                        icon: Icons.lock_outline_rounded),
                ]),
              ],
            ),
          ),
          if (e.score != null)
            Column(children: [
              Text('${e.score}',
                  style: TextStyle(
                      fontSize: 24,
                      fontWeight: FontWeight.w800,
                      color: e.score! >= 70 ? AppColors.success : AppColors.danger)),
              const Text('Nilai', style: TextStyle(fontSize: 11, color: AppColors.textMuted)),
            ])
          else
            const Icon(Icons.chevron_right_rounded, color: AppColors.textMuted),
        ],
      ),
    );
  }
}

/// Layar mengerjakan ujian. Sisa waktu dari server; jawaban dikirim otomatis tiap berubah.
class UjianKerjaScreen extends StatefulWidget {
  final ExamSession session;

  const UjianKerjaScreen({super.key, required this.session});

  @override
  State<UjianKerjaScreen> createState() => _UjianKerjaScreenState();
}

class _UjianKerjaScreenState extends State<UjianKerjaScreen> with WidgetsBindingObserver {
  late final List<ExamQuestionItem> _qs = widget.session.questions;
  late final DateTime _deadline = DateTime.now().add(Duration(seconds: widget.session.remainingSeconds));
  final _answers = <int, String>{};
  final _dirty = <int>{};
  final _text = <int, TextEditingController>{};
  int _current = 0;
  int _remaining = 0;
  Timer? _tick;
  Timer? _debounce;
  bool _saving = false;
  bool _saveFailed = false;
  bool _submitting = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    for (final q in _qs) {
      if (q.answer != null) _answers[q.id] = q.answer!;
      if (!q.isChoice) _text[q.id] = TextEditingController(text: q.answer ?? '');
    }
    _remaining = widget.session.remainingSeconds;
    _tick = Timer.periodic(const Duration(seconds: 1), (_) => _onTick());
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _tick?.cancel();
    _debounce?.cancel();
    for (final c in _text.values) {
      c.dispose();
    }
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    // Keluar sebentar dari app: simpan dulu yang belum terkirim.
    if (state != AppLifecycleState.resumed) _flush();
  }

  void _onTick() {
    final left = _deadline.difference(DateTime.now()).inSeconds;
    setState(() => _remaining = left < 0 ? 0 : left);
    if (left <= 0) _submit(auto: true);
    // Gagal simpan: coba lagi tiap 10 detik.
    if (_saveFailed && left % 10 == 0) _flush();
  }

  void _setAnswer(int id, String value, {bool typing = false}) {
    setState(() {
      _answers[id] = value;
      _dirty.add(id);
    });
    _debounce?.cancel();
    _debounce = Timer(Duration(milliseconds: typing ? 1500 : 300), _flush);
  }

  Future<void> _flush() async {
    if (_saving || _dirty.isEmpty || _submitting) return;
    final batch = {for (final id in _dirty) id: _answers[id] ?? ''};
    setState(() => _saving = true);
    try {
      await AppConfig.repository.saveExamAnswers(widget.session.attemptId, batch);
      // Hanya hapus tanda "belum terkirim" kalau jawabannya tidak berubah selama dikirim.
      batch.forEach((id, v) {
        if ((_answers[id] ?? '') == v) _dirty.remove(id);
      });
      _saveFailed = false;
    } catch (e) {
      _saveFailed = true;
      if (mounted && '$e'.contains('Waktu habis')) _submit(auto: true);
    } finally {
      if (mounted) setState(() => _saving = false);
    }
    if (_dirty.isNotEmpty && !_saveFailed) _flush();
  }

  bool _answered(ExamQuestionItem q) => (_answers[q.id] ?? '').trim().isNotEmpty;

  Future<void> _submit({bool auto = false}) async {
    if (_submitting) return;
    if (!auto) {
      final empty = _qs.where((q) => !_answered(q)).length;
      final ok = await showDialog<bool>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: const Text('Kumpulkan ujian?'),
          content: Text(empty > 0
              ? 'Masih ada $empty soal yang belum dijawab. Setelah dikumpulkan, jawaban tidak bisa diubah.'
              : 'Semua soal sudah dijawab. Setelah dikumpulkan, jawaban tidak bisa diubah.'),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Periksa lagi')),
            ElevatedButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Kumpulkan')),
          ],
        ),
      );
      if (ok != true || _submitting || !mounted) return;
    }
    _tick?.cancel();
    _debounce?.cancel();
    setState(() => _submitting = true);
    final nav = Navigator.of(context);
    try {
      // Kirim semua jawaban sekali lagi supaya yang belum tersimpan ikut terkirim.
      final result = await AppConfig.repository.submitExam(widget.session.attemptId, Map.of(_answers));
      if (!mounted) return;
      nav.pushReplacement(MaterialPageRoute(builder: (_) => UjianHasilScreen(result: result, auto: auto)));
    } catch (e) {
      if (!mounted) return;
      setState(() => _submitting = false);
      if (auto) {
        // Server tetap mengumpulkan otomatis saat waktu habis; jawaban yang sudah tersimpan aman.
        showSnack(context, 'Waktu habis. Jawaban yang sudah tersimpan dikumpulkan otomatis oleh server.');
        nav.pop();
      } else {
        _tick = Timer.periodic(const Duration(seconds: 1), (_) => _onTick());
        showSnack(context, '$e');
      }
    }
  }

  Future<bool> _confirmLeave() async {
    await _flush();
    if (!mounted) return false;
    return await showDialog<bool>(
          context: context,
          builder: (ctx) => AlertDialog(
            title: const Text('Tinggalkan ujian?'),
            content: Text(_dirty.isEmpty
                ? 'Jawaban kamu sudah tersimpan, kamu bisa lanjut nanti. Tapi waktu tetap berjalan.'
                : 'Ada jawaban yang belum tersimpan (cek internet). Waktu tetap berjalan.'),
            actions: [
              TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Lanjut ujian')),
              TextButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Keluar')),
            ],
          ),
        ) ??
        false;
  }

  String get _clock {
    final h = _remaining ~/ 3600, m = (_remaining % 3600) ~/ 60, s = _remaining % 60;
    final mm = m.toString().padLeft(2, '0'), ss = s.toString().padLeft(2, '0');
    return h > 0 ? '$h:$mm:$ss' : '$mm:$ss';
  }

  @override
  Widget build(BuildContext context) {
    final warn = _remaining <= 300;
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) async {
        if (didPop || _submitting) return;
        final nav = Navigator.of(context);
        if (await _confirmLeave()) nav.pop();
      },
      child: Scaffold(
        appBar: AppBar(
          title: Text(widget.session.title, maxLines: 1, overflow: TextOverflow.ellipsis),
          actions: [
            Container(
              margin: const EdgeInsets.only(right: 12),
              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
              decoration: BoxDecoration(
                color: (warn ? AppColors.danger : AppColors.primary).withValues(alpha: 0.12),
                borderRadius: BorderRadius.circular(20),
              ),
              child: Row(children: [
                Icon(Icons.timer_outlined, size: 16, color: warn ? AppColors.danger : AppColors.primary),
                const SizedBox(width: 4),
                Text(_clock,
                    style: TextStyle(
                        fontWeight: FontWeight.w800,
                        fontFeatures: const [FontFeature.tabularFigures()],
                        color: warn ? AppColors.danger : AppColors.primary)),
              ]),
            ),
          ],
        ),
        body: _submitting
            ? const Center(
                child: Column(mainAxisSize: MainAxisSize.min, children: [
                CircularProgressIndicator(),
                SizedBox(height: 12),
                Text('Mengumpulkan jawaban...'),
              ]))
            : Column(
                children: [
                  _navigator(),
                  _saveStatus(),
                  Expanded(child: _question(_qs[_current])),
                  _bottomBar(),
                ],
              ),
      ),
    );
  }

  Widget _navigator() => SizedBox(
        height: 52,
        child: ListView.separated(
          scrollDirection: Axis.horizontal,
          padding: const EdgeInsets.fromLTRB(12, 10, 12, 6),
          itemCount: _qs.length,
          separatorBuilder: (_, __) => const SizedBox(width: 6),
          itemBuilder: (_, i) {
            final active = i == _current;
            final done = _answered(_qs[i]);
            return InkWell(
              onTap: () => setState(() => _current = i),
              borderRadius: BorderRadius.circular(8),
              child: Container(
                width: 36,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  color: active ? AppColors.primary : (done ? AppColors.primaryLight : Colors.white),
                  borderRadius: BorderRadius.circular(8),
                  border: Border.all(color: active ? AppColors.primary : AppColors.border),
                ),
                child: Text('${i + 1}',
                    style: TextStyle(
                        fontWeight: FontWeight.w700,
                        color: active ? Colors.white : (done ? AppColors.primary : AppColors.text))),
              ),
            );
          },
        ),
      );

  Widget _saveStatus() {
    final (text, color) = _saveFailed
        ? ('Belum tersimpan, cek koneksi internet', AppColors.danger)
        : (_saving || _dirty.isNotEmpty)
            ? ('Menyimpan...', AppColors.textMuted)
            : ('Jawaban tersimpan', AppColors.success);
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 16),
      child: Row(children: [
        Icon(_saveFailed ? Icons.cloud_off_rounded : Icons.cloud_done_rounded, size: 14, color: color),
        const SizedBox(width: 4),
        Text(text, style: TextStyle(fontSize: 12, color: color)),
        const Spacer(),
        Text('${_qs.where(_answered).length}/${_qs.length} dijawab',
            style: const TextStyle(fontSize: 12, color: AppColors.textMuted)),
      ]),
    );
  }

  Widget _question(ExamQuestionItem q) {
    return ListView(
      key: ValueKey(q.id),
      padding: const EdgeInsets.all(16),
      children: [
        Text('Soal ${_current + 1} dari ${_qs.length} · ${q.points} poin',
            style: const TextStyle(color: AppColors.textMuted, fontSize: 12.5)),
        const SizedBox(height: 8),
        Text(q.question, style: const TextStyle(fontSize: 16.5, fontWeight: FontWeight.w600, height: 1.4)),
        const SizedBox(height: 16),
        if (q.isChoice)
          for (var i = 0; i < q.options.length; i++) ...[
            _option(q, q.options[i], q.type == 'pg' ? String.fromCharCode(65 + i) : null),
            const SizedBox(height: 10),
          ]
        else
          TextField(
            controller: _text[q.id],
            minLines: q.type == 'esai' ? 6 : 1,
            maxLines: q.type == 'esai' ? 14 : 1,
            maxLength: 5000,
            textInputAction: q.type == 'esai' ? TextInputAction.newline : TextInputAction.done,
            decoration: InputDecoration(
              hintText: q.type == 'esai' ? 'Tulis jawaban kamu di sini' : 'Jawaban singkat',
              counterText: '',
              filled: true,
              fillColor: Colors.white,
              border: OutlineInputBorder(borderRadius: BorderRadius.circular(12)),
            ),
            onChanged: (v) => _setAnswer(q.id, v, typing: true),
          ),
      ],
    );
  }

  Widget _option(ExamQuestionItem q, ExamOption o, String? letter) {
    final selected = _answers[q.id] == o.value;
    return AppCard(
      padding: const EdgeInsets.all(14),
      color: selected ? AppColors.primaryLight : null,
      onTap: () => _setAnswer(q.id, o.value),
      child: Row(
        children: [
          CircleAvatar(
            radius: 14,
            backgroundColor: selected ? AppColors.primary : AppColors.background,
            child: letter != null
                ? Text(letter,
                    style: TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w700,
                        color: selected ? Colors.white : AppColors.text))
                : Icon(o.value == 'true' ? Icons.check_rounded : Icons.close_rounded,
                    size: 16, color: selected ? Colors.white : AppColors.text),
          ),
          const SizedBox(width: 12),
          Expanded(child: Text(o.text, style: const TextStyle(fontSize: 15))),
        ],
      ),
    );
  }

  Widget _bottomBar() {
    final last = _current == _qs.length - 1;
    return SafeArea(
      top: false,
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
        child: Row(
          children: [
            if (_current > 0) ...[
              Expanded(
                child: OutlinedButton(
                  onPressed: () => setState(() => _current--),
                  child: const Text('Sebelumnya'),
                ),
              ),
              const SizedBox(width: 12),
            ],
            Expanded(
              child: ElevatedButton(
                onPressed: () {
                  FocusScope.of(context).unfocus();
                  if (last) {
                    _submit();
                  } else {
                    setState(() => _current++);
                  }
                },
                child: Text(last ? 'Kumpulkan' : 'Berikutnya'),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Hasil setelah dikumpulkan.
class UjianHasilScreen extends StatelessWidget {
  final ExamResult result;
  final bool auto;

  const UjianHasilScreen({super.key, required this.result, this.auto = false});

  @override
  Widget build(BuildContext context) {
    final score = result.score;
    return Scaffold(
      appBar: AppBar(title: Text(result.title)),
      body: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Icon(
                score == null
                    ? Icons.hourglass_top_rounded
                    : (score >= 70 ? Icons.emoji_events_rounded : Icons.check_circle_rounded),
                size: 80,
                color: score != null && score >= 70 ? AppColors.gold : AppColors.primary),
            const SizedBox(height: 16),
            Text(auto ? 'Waktu habis, jawaban dikumpulkan' : 'Ujian sudah dikumpulkan',
                textAlign: TextAlign.center,
                style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700)),
            const SizedBox(height: 12),
            if (score != null) ...[
              const Text('Nilai Kamu',
                  textAlign: TextAlign.center, style: TextStyle(color: AppColors.textMuted)),
              Text('$score',
                  textAlign: TextAlign.center,
                  style: TextStyle(fontSize: 56, fontWeight: FontWeight.w800, color: AppColors.primary)),
            ] else
              Text(
                  result.scoreHidden
                      ? 'Nilai akan diumumkan oleh tutor.'
                      : 'Ada soal esai yang sedang dinilai tutor. Nilai muncul di menu Nilai setelah dinilai.',
                  textAlign: TextAlign.center,
                  style: const TextStyle(color: AppColors.textMuted)),
            const SizedBox(height: 32),
            if (result.canReview) ...[
              OutlinedButton(
                onPressed: () => Navigator.of(context).pushReplacement(
                    MaterialPageRoute(builder: (_) => UjianReviewScreen(attemptId: result.attemptId))),
                child: const Text('Lihat Pembahasan'),
              ),
              const SizedBox(height: 10),
            ],
            ElevatedButton(onPressed: () => Navigator.of(context).pop(), child: const Text('Kembali')),
          ],
        ),
      ),
    );
  }
}

/// Pembahasan: jawaban kamu vs kunci, dibuka setelah ujian ditutup (kalau diizinkan).
class UjianReviewScreen extends StatelessWidget {
  final int attemptId;

  const UjianReviewScreen({super.key, required this.attemptId});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Pembahasan')),
      body: Loader<ExamReview>(
        future: AppConfig.repository.examReview(attemptId),
        builder: (r) => ListView(
          padding: const EdgeInsets.all(16),
          children: [
            AppCard(
              child: Row(children: [
                Expanded(child: Text(r.result.title, style: const TextStyle(fontWeight: FontWeight.w700))),
                Text(r.result.score == null ? '-' : '${r.result.score}',
                    style: TextStyle(fontSize: 24, fontWeight: FontWeight.w800, color: AppColors.primary)),
              ]),
            ),
            const SizedBox(height: 12),
            for (final q in r.items) ...[_item(q), const SizedBox(height: 10)],
          ],
        ),
      ),
    );
  }

  Widget _item(ExamReviewItem q) {
    final full = q.points != null && q.points == q.maxPoints;
    final color = q.points == null ? AppColors.warning : (full ? AppColors.success : AppColors.danger);
    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(children: [
            Text('Soal ${q.number}', style: const TextStyle(color: AppColors.textMuted, fontSize: 12.5)),
            const Spacer(),
            StatusChip(
                label: q.points == null ? 'Belum dinilai' : '${q.points}/${q.maxPoints} poin', color: color),
          ]),
          const SizedBox(height: 6),
          Text(q.question, style: const TextStyle(fontWeight: FontWeight.w600)),
          const SizedBox(height: 8),
          Text('Jawaban kamu: ${q.yourAnswer}', style: TextStyle(color: color)),
          if (q.correctAnswer != null)
            Text('Jawaban benar: ${q.correctAnswer}', style: const TextStyle(color: AppColors.success)),
        ],
      ),
    );
  }
}
