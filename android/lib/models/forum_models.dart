/// Forum diskusi per mapel + timeline tenggat.
DateTime _date(dynamic v) => DateTime.tryParse('${v ?? ''}')?.toLocal() ?? DateTime.now();

class ForumAuthor {
  final int id;
  final String name;
  final String role; // student, tutor, admin

  const ForumAuthor({required this.id, required this.name, required this.role});

  bool get isStaff => role == 'tutor' || role == 'admin';

  factory ForumAuthor.fromJson(Map<String, dynamic> j) =>
      ForumAuthor(id: j['id'] ?? 0, name: j['name'] ?? '', role: j['role'] ?? 'student');
}

class ForumCourse {
  final int id;
  final String name;
  final String group;
  final int topicsCount;
  final DateTime? lastActivityAt;

  const ForumCourse(
      {required this.id, required this.name, required this.group, required this.topicsCount, this.lastActivityAt});

  factory ForumCourse.fromJson(Map<String, dynamic> j) => ForumCourse(
        id: j['id'],
        name: j['name'] ?? '',
        group: j['group'] ?? '',
        topicsCount: j['topics_count'] ?? 0,
        lastActivityAt: j['last_activity_at'] == null ? null : _date(j['last_activity_at']),
      );
}

class ForumReply {
  final int id;
  final String body;
  final String? photoUrl;
  final ForumAuthor author;
  final bool isAnswer;
  final DateTime createdAt;
  final bool canDelete;

  const ForumReply({
    required this.id,
    required this.body,
    this.photoUrl,
    required this.author,
    required this.isAnswer,
    required this.createdAt,
    required this.canDelete,
  });

  factory ForumReply.fromJson(Map<String, dynamic> j) => ForumReply(
        id: j['id'],
        body: j['body'] ?? '',
        photoUrl: j['photo_url'],
        author: ForumAuthor.fromJson(j['author'] ?? const {}),
        isAnswer: j['is_answer'] ?? false,
        createdAt: _date(j['created_at']),
        canDelete: j['can_delete'] ?? false,
      );
}

class ForumTopic {
  final int id;
  final int courseId;
  final String courseName;
  final String title;
  final String body;
  final String? photoUrl;
  final ForumAuthor author;
  final bool pinned;
  final bool locked;
  final int repliesCount;
  final bool answered;
  final DateTime createdAt;
  final DateTime lastActivityAt;
  final bool canDelete;
  final bool canModerate;

  /// Hanya terisi di detail topik.
  final List<ForumReply> replies;

  const ForumTopic({
    required this.id,
    required this.courseId,
    required this.courseName,
    required this.title,
    required this.body,
    this.photoUrl,
    required this.author,
    required this.pinned,
    required this.locked,
    required this.repliesCount,
    required this.answered,
    required this.createdAt,
    required this.lastActivityAt,
    required this.canDelete,
    required this.canModerate,
    this.replies = const [],
  });

  factory ForumTopic.fromJson(Map<String, dynamic> j) => ForumTopic(
        id: j['id'],
        courseId: j['course_id'] ?? 0,
        courseName: j['course_name'] ?? '',
        title: j['title'] ?? '',
        body: j['body'] ?? '',
        photoUrl: j['photo_url'],
        author: ForumAuthor.fromJson(j['author'] ?? const {}),
        pinned: j['pinned'] ?? false,
        locked: j['locked'] ?? false,
        repliesCount: j['replies_count'] ?? 0,
        answered: j['answered'] ?? false,
        createdAt: _date(j['created_at']),
        lastActivityAt: _date(j['last_activity_at']),
        canDelete: j['can_delete'] ?? false,
        canModerate: j['can_moderate'] ?? false,
        replies: [
          for (final r in (j['replies'] as List? ?? [])) ForumReply.fromJson(r as Map<String, dynamic>),
        ],
      );
}

/// Satu baris timeline: tugas atau ujian.
/// [status]: selesai, terlambat, akan_datang (ujian belum dibuka), menunggu.
class TimelineItem {
  final String type; // tugas, ujian
  final int id;
  final int courseId;
  final String courseName;
  final String title;
  final DateTime? startsAt;
  final DateTime dueAt;
  final String status;

  const TimelineItem({
    required this.type,
    required this.id,
    required this.courseId,
    required this.courseName,
    required this.title,
    this.startsAt,
    required this.dueAt,
    required this.status,
  });

  bool get done => status == 'selesai';

  factory TimelineItem.fromJson(Map<String, dynamic> j) => TimelineItem(
        type: j['type'] ?? 'tugas',
        id: j['id'],
        courseId: j['course_id'] ?? 0,
        courseName: j['course_name'] ?? '',
        title: j['title'] ?? '',
        startsAt: j['starts_at'] == null ? null : _date(j['starts_at']),
        dueAt: _date(j['due_at']),
        status: j['status'] ?? 'menunggu',
      );
}
