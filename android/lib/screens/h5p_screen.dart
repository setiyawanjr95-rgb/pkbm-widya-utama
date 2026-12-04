import 'dart:convert';

import 'package:flutter/material.dart';

import '../data/repository.dart';
import '../models/models.dart';
import '../widgets/common.dart';
import '../widgets/h5p_view.dart';

/// Layar penuh untuk konten interaktif H5P. Skor akhir otomatis dikirim ke rekap nilai.
class H5pScreen extends StatefulWidget {
  final LearningMaterial material;

  const H5pScreen({super.key, required this.material});

  @override
  State<H5pScreen> createState() => _H5pScreenState();
}

class _H5pScreenState extends State<H5pScreen> {
  int? _best;

  @override
  void initState() {
    super.initState();
    // Konten tanpa nilai minimal (presentasi, flashcard) dihitung selesai saat dibuka;
    // yang punya nilai minimal baru selesai kalau skornya cukup.
    if (!widget.material.done && !widget.material.completesByScore) {
      AppConfig.repository.completeMaterial(widget.material.id).ignore();
    }
  }

  Future<void> _onMessage(String raw) async {
    final Map<String, dynamic> msg;
    try {
      msg = jsonDecode(raw) as Map<String, dynamic>;
    } on FormatException {
      return;
    }
    if (msg['type'] != 'pkbm-h5p' || msg['event'] != 'score') return;
    final score = (msg['score'] as num?) ?? 0;
    final max = (msg['max'] as num?) ?? 0;
    if (max <= 0) return;
    try {
      final r = await AppConfig.repository.submitH5p(widget.material.id, score, max);
      if (!mounted) return;
      setState(() => _best = r.best);
      final base = r.score < r.best
          ? 'Skor ${r.score}. Nilai terbaikmu tetap ${r.best}'
          : 'Skor ${r.score} tersimpan di Nilai';
      showSnack(
          context,
          r.minScore == null
              ? base
              : (r.passed ? '$base. Materi selesai!' : '$base. Perlu minimal ${r.minScore} supaya selesai'));
    } catch (e) {
      if (mounted) showSnack(context, '$e');
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(widget.material.title, maxLines: 1, overflow: TextOverflow.ellipsis),
        actions: [
          if (_best != null)
            Padding(
              padding: const EdgeInsets.only(right: 12),
              child: Center(
                child: StatusChip(
                    label: 'Terbaik $_best', color: Colors.white, icon: Icons.star_rounded),
              ),
            ),
        ],
      ),
      body: H5pView(url: widget.material.h5pUrl!, onMessage: _onMessage),
    );
  }
}
