/// Model ujian berwaktu (CBT). Waktu & nilai dipegang server; app hanya menampilkan
/// dan mengirim jawaban.
DateTime _date(dynamic v) => DateTime.tryParse('${v ?? ''}')?.toLocal() ?? DateTime.now();

/// Status ujian untuk warga belajar: akan_datang, dibuka, dikerjakan, selesai, ditutup.
class ExamInfo {
  final int id;
  final String courseName;
  final String title;
  final String description;
  final DateTime opensAt;
  final DateTime closesAt;
  final int durationMinutes;
  final int questionCount;
  final int maxAttempts;
  final int attemptsUsed;
  final bool requireFace;
  final String status;
  final bool canStart;

  /// Syarat ujian: jumlah materi mapel yang belum selesai (0 = boleh mulai).
  final int materialsRemaining;
  final int? ongoingAttemptId;
  final int? lastAttemptId;
  final int? score;
  final bool waitingGrading;
  final bool canReview;

  const ExamInfo({
    required this.id,
    required this.courseName,
    required this.title,
    required this.description,
    required this.opensAt,
    required this.closesAt,
    required this.durationMinutes,
    required this.questionCount,
    required this.maxAttempts,
    required this.attemptsUsed,
    required this.requireFace,
    required this.status,
    required this.canStart,
    this.materialsRemaining = 0,
    this.ongoingAttemptId,
    this.lastAttemptId,
    this.score,
    this.waitingGrading = false,
    this.canReview = false,
  });

  factory ExamInfo.fromJson(Map<String, dynamic> j) => ExamInfo(
        id: j['id'],
        courseName: j['course_name'] ?? '',
        title: j['title'] ?? '',
        description: j['description'] ?? '',
        opensAt: _date(j['opens_at']),
        closesAt: _date(j['closes_at']),
        durationMinutes: j['duration_minutes'] ?? 0,
        questionCount: j['question_count'] ?? 0,
        maxAttempts: j['max_attempts'] ?? 1,
        attemptsUsed: j['attempts_used'] ?? 0,
        requireFace: j['require_face'] ?? false,
        status: j['status'] ?? 'ditutup',
        canStart: j['can_start'] ?? false,
        materialsRemaining: j['materials_remaining'] ?? 0,
        ongoingAttemptId: j['ongoing_attempt_id'],
        lastAttemptId: j['last_attempt_id'],
        score: j['score'],
        waitingGrading: j['waiting_grading'] ?? false,
        canReview: j['can_review'] ?? false,
      );
}

class ExamOption {
  final String value;
  final String text;

  const ExamOption(this.value, this.text);
}

/// Satu soal. [type]: pg, bs, isian, esai. [answer] = jawaban tersimpan di server.
class ExamQuestionItem {
  final int id;
  final String type;
  final String question;
  final int points;
  final List<ExamOption> options;
  final String? answer;

  const ExamQuestionItem({
    required this.id,
    required this.type,
    required this.question,
    required this.points,
    required this.options,
    this.answer,
  });

  bool get isChoice => type == 'pg' || type == 'bs';

  factory ExamQuestionItem.fromJson(Map<String, dynamic> j) => ExamQuestionItem(
        id: j['id'],
        type: j['type'] ?? 'pg',
        question: j['question'] ?? '',
        points: j['points'] ?? 1,
        options: [
          for (final o in (j['options'] as List? ?? []))
            ExamOption('${o['value']}', '${o['text'] ?? ''}'),
        ],
        answer: j['answer'],
      );
}

class ExamResult {
  final int attemptId;
  final String title;
  final int? score;
  final bool scoreHidden;
  final bool waitingGrading;
  final bool canReview;

  const ExamResult({
    required this.attemptId,
    required this.title,
    this.score,
    this.scoreHidden = false,
    this.waitingGrading = false,
    this.canReview = false,
  });

  factory ExamResult.fromJson(Map<String, dynamic> j) => ExamResult(
        attemptId: j['attempt_id'],
        title: j['title'] ?? '',
        score: j['score'],
        scoreHidden: j['score_hidden'] ?? false,
        waitingGrading: j['waiting_grading'] ?? false,
        canReview: j['can_review'] ?? false,
      );
}

/// Pengerjaan yang sedang berjalan, atau [result] kalau sudah selesai.
class ExamSession {
  final int attemptId;
  final String title;
  final String courseName;
  final int remainingSeconds;
  final List<ExamQuestionItem> questions;
  final ExamResult? result;

  const ExamSession({
    required this.attemptId,
    required this.title,
    required this.courseName,
    required this.remainingSeconds,
    required this.questions,
    this.result,
  });

  bool get finished => result != null;

  factory ExamSession.fromJson(Map<String, dynamic> j) {
    if (j['finished'] == true) {
      final r = ExamResult.fromJson(j['result']);
      return ExamSession(
          attemptId: r.attemptId,
          title: r.title,
          courseName: '',
          remainingSeconds: 0,
          questions: const [],
          result: r);
    }
    return ExamSession(
      attemptId: j['attempt_id'],
      title: j['title'] ?? '',
      courseName: j['course_name'] ?? '',
      remainingSeconds: j['remaining_seconds'] ?? 0,
      questions: [
        for (final q in (j['questions'] as List? ?? []))
          ExamQuestionItem.fromJson(q as Map<String, dynamic>),
      ],
    );
  }
}

class ExamReviewItem {
  final int number;
  final String type;
  final String question;
  final String yourAnswer;
  final String? correctAnswer;
  final int? points;
  final int maxPoints;

  const ExamReviewItem({
    required this.number,
    required this.type,
    required this.question,
    required this.yourAnswer,
    this.correctAnswer,
    this.points,
    required this.maxPoints,
  });

  factory ExamReviewItem.fromJson(Map<String, dynamic> j) => ExamReviewItem(
        number: j['number'] ?? 0,
        type: j['type'] ?? 'pg',
        question: j['question'] ?? '',
        yourAnswer: j['your_answer'] ?? '',
        correctAnswer: j['correct_answer'],
        points: j['points'],
        maxPoints: j['max_points'] ?? 1,
      );
}

class ExamReview {
  final ExamResult result;
  final List<ExamReviewItem> items;

  const ExamReview({required this.result, required this.items});

  factory ExamReview.fromJson(Map<String, dynamic> j) => ExamReview(
        result: ExamResult.fromJson(j),
        items: [
          for (final q in (j['questions'] as List? ?? []))
            ExamReviewItem.fromJson(q as Map<String, dynamic>),
        ],
      );
}
