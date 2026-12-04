import 'package:flutter/material.dart';

import '../core/theme.dart';

/// Kunci ikon & warna dari server (diatur di admin panel) -> ikon & warna Flutter.
IconData iconFromKey(String? key) => switch (key) {
      'calculate' => Icons.calculate_rounded,
      'menu_book' => Icons.menu_book_rounded,
      'translate' => Icons.translate_rounded,
      'science' => Icons.science_rounded,
      'public' => Icons.public_rounded,
      'flag' => Icons.flag_rounded,
      'mosque' => Icons.mosque_rounded,
      'palette' => Icons.palette_rounded,
      'computer' => Icons.computer_rounded,
      'sports' => Icons.sports_soccer_rounded,
      'work' => Icons.handyman_rounded,
      _ => Icons.book_rounded,
    };

Color colorFromKey(String? key) => switch (key) {
      'success' => AppColors.success,
      'danger' => AppColors.danger,
      'warning' => AppColors.warning,
      _ => AppColors.primary,
    };

DateTime _date(dynamic v) => DateTime.tryParse('${v ?? ''}')?.toLocal() ?? DateTime.now();

class Student {
  final String name;
  final String nisn;
  final String paket;
  final String kelas;
  final String email;
  final String phone;
  final String address;

  /// none / pending / approved / rejected. Absen hadir butuh approved.
  final String faceStatus;

  /// Alasan dari admin kalau foto wajah ditolak.
  final String? faceNote;

  const Student({
    required this.name,
    required this.nisn,
    required this.paket,
    required this.kelas,
    required this.email,
    required this.phone,
    required this.address,
    this.faceStatus = 'none',
    this.faceNote,
  });

  bool get faceApproved => faceStatus == 'approved';

  factory Student.fromJson(Map<String, dynamic> j) => Student(
        name: j['name'] ?? '',
        nisn: j['nisn'] ?? '',
        paket: j['paket'] ?? '',
        kelas: j['kelas'] ?? '',
        email: j['email'] ?? '',
        phone: j['phone'] ?? '',
        address: j['address'] ?? '',
        faceStatus: j['face_status'] ?? 'none',
        faceNote: j['face_note'],
      );
}

class Course {
  final int id;
  final String name;
  final String paket;
  final int totalMateri;
  final int totalTugas;
  final double progress;
  final bool finished;
  final IconData icon;
  final Color color;

  const Course({
    required this.id,
    required this.name,
    required this.paket,
    required this.totalMateri,
    required this.totalTugas,
    required this.progress,
    this.finished = false,
    required this.icon,
    required this.color,
  });

  factory Course.fromJson(Map<String, dynamic> j) => Course(
        id: j['id'],
        name: j['name'] ?? '',
        paket: j['paket'] ?? '',
        totalMateri: j['total_materi'] ?? 0,
        totalTugas: j['total_tugas'] ?? 0,
        progress: (j['progress'] ?? 0).toDouble(),
        finished: j['finished'] ?? false,
        icon: iconFromKey(j['icon']),
        color: colorFromKey(j['color']),
      );
}

enum ContentType { pdf, video, quiz, h5p, assignment }

class LearningMaterial {
  final int id;
  final int courseId;
  final String title;
  final ContentType type;
  final String meta;
  final String description;
  final bool done;
  final String? attachmentName;
  final String? attachmentSize;
  final String? url;

  /// Halaman pemutar konten interaktif H5P, null kalau materi tidak punya H5P.
  final String? h5pUrl;

  /// Mapel berurutan: terkunci sampai materi sebelumnya selesai.
  final bool locked;
  final String? lockReason;

  /// Kuis/H5P: nilai minimal supaya dihitung selesai (null = asal dikerjakan).
  final int? minScore;

  const LearningMaterial({
    required this.id,
    required this.courseId,
    required this.title,
    required this.type,
    required this.meta,
    required this.description,
    this.done = false,
    this.attachmentName,
    this.attachmentSize,
    this.url,
    this.h5pUrl,
    this.locked = false,
    this.lockReason,
    this.minScore,
  });

  /// PDF/video (dan H5P tanpa nilai minimal) selesai lewat tombol "Tandai selesai".
  bool get completesByScore => type == ContentType.quiz || (type == ContentType.h5p && minScore != null);

  factory LearningMaterial.fromJson(Map<String, dynamic> j) => LearningMaterial(
        id: j['id'],
        courseId: j['course_id'],
        title: j['title'] ?? '',
        type: ContentType.values.firstWhere((t) => t.name == j['type'],
            orElse: () => ContentType.pdf),
        meta: j['meta'] ?? '',
        description: j['description'] ?? '',
        done: j['done'] ?? false,
        attachmentName: j['attachment_name'],
        attachmentSize: j['attachment_size'],
        url: j['url'],
        h5pUrl: j['h5p_url'],
        locked: j['locked'] ?? false,
        lockReason: j['lock_reason'],
        minScore: j['min_score'],
      );
}

class H5pResult {
  final int score;
  final int best;
  final bool passed;
  final int? minScore;

  const H5pResult({required this.score, required this.best, this.passed = true, this.minScore});
}

class QuizQuestion {
  final int id;
  final String text;
  final List<String> options;

  const QuizQuestion({required this.id, required this.text, required this.options});

  factory QuizQuestion.fromJson(Map<String, dynamic> j) => QuizQuestion(
        id: j['id'],
        text: j['question'] ?? '',
        options: List<String>.from(j['options'] ?? const []),
      );
}

/// Hasil kuis yang dinilai server.
class QuizResult {
  final int score;
  final int correct;
  final int total;

  /// Nilai mencapai nilai minimal (materi dihitung selesai).
  final bool passed;
  final int? minScore;

  const QuizResult(
      {required this.score, required this.correct, required this.total, this.passed = true, this.minScore});
}

enum TaskStatus { belum, dikumpulkan, dinilai }

class Assignment {
  final int id;
  final int courseId;
  final String courseName;
  final String title;
  final DateTime deadline;
  final String instruction;
  final String attachmentName;
  final String attachmentSize;
  final String? attachmentUrl;
  final TaskStatus status;
  final int? score;
  final String? feedback;

  const Assignment({
    required this.id,
    required this.courseId,
    required this.courseName,
    required this.title,
    required this.deadline,
    required this.instruction,
    required this.attachmentName,
    required this.attachmentSize,
    this.attachmentUrl,
    this.status = TaskStatus.belum,
    this.score,
    this.feedback,
  });

  factory Assignment.fromJson(Map<String, dynamic> j) => Assignment(
        id: j['id'],
        courseId: j['course_id'],
        courseName: j['course_name'] ?? '',
        title: j['title'] ?? '',
        deadline: _date(j['deadline']),
        instruction: j['instruction'] ?? '',
        attachmentName: j['attachment_name'] ?? '',
        attachmentSize: j['attachment_size'] ?? '',
        attachmentUrl: j['attachment_url'],
        status: TaskStatus.values.firstWhere((s) => s.name == j['status'],
            orElse: () => TaskStatus.belum),
        score: j['score'],
        feedback: j['feedback'],
      );
}

class Grade {
  final String courseName;
  final String category; // Tugas / Kuis
  final int score;
  final IconData icon;
  final Color color;

  const Grade({
    required this.courseName,
    required this.category,
    required this.score,
    required this.icon,
    required this.color,
  });

  factory Grade.fromJson(Map<String, dynamic> j) => Grade(
        courseName: j['course_name'] ?? '',
        category: j['category'] ?? '',
        score: j['score'] ?? 0,
        icon: iconFromKey(j['icon']),
        color: colorFromKey(j['color']),
      );

  /// Sama dengan skala rapor (KKM bawaan 70): A >= 90, B >= 80, C >= 70, D di bawahnya.
  String get predicate {
    if (score >= 90) return 'Sangat baik';
    if (score >= 80) return 'Baik';
    if (score >= 70) return 'Cukup';
    return 'Perlu bimbingan';
  }
}

class Schedule {
  final int id;
  final DateTime date;
  final String courseName;
  final String time;
  final String tutor;
  final String room;
  final String? meetingUrl;

  /// false = jadwal tanpa absen (misal jadwal lama sebelum fitur absen ada).
  final bool trackAttendance;

  /// hadir / izin / sakit / alpa, atau null kalau belum absen dan jadwal belum selesai.
  final String? attendanceStatus;
  final DateTime? checkedInAt;
  final bool canCheckIn;
  final bool canRequestLeave;

  const Schedule({
    this.id = 0,
    required this.date,
    required this.courseName,
    required this.time,
    required this.tutor,
    required this.room,
    this.meetingUrl,
    this.trackAttendance = true,
    this.attendanceStatus,
    this.checkedInAt,
    this.canCheckIn = false,
    this.canRequestLeave = false,
  });

  factory Schedule.fromJson(Map<String, dynamic> j) => Schedule(
        id: j['id'] ?? 0,
        date: DateTime.parse(j['date']),
        courseName: j['course_name'] ?? '',
        time: j['time'] ?? '',
        tutor: j['tutor'] ?? '-',
        room: j['room'] ?? '-',
        meetingUrl: (j['meeting_url'] as String?)?.isNotEmpty == true ? j['meeting_url'] : null,
        trackAttendance: j['track_attendance'] ?? true,
        attendanceStatus: j['attendance_status'],
        checkedInAt: j['checked_in_at'] != null ? DateTime.parse(j['checked_in_at']).toLocal() : null,
        canCheckIn: j['can_check_in'] ?? false,
        canRequestLeave: j['can_request_leave'] ?? false,
      );

  bool get isToday {
    final now = DateTime.now();
    return date.year == now.year && date.month == now.month && date.day == now.day;
  }
}

class Announcement {
  final String title;
  final String body;
  final DateTime date;

  const Announcement({required this.title, required this.body, required this.date});

  factory Announcement.fromJson(Map<String, dynamic> j) =>
      Announcement(title: j['title'] ?? '', body: j['body'] ?? '', date: _date(j['date']));
}

class AppNotification {
  final String title;
  final String body;
  final String time;
  final IconData icon;
  final bool read;

  const AppNotification({
    required this.title,
    required this.body,
    required this.time,
    required this.icon,
    this.read = false,
  });

  factory AppNotification.fromJson(Map<String, dynamic> j) => AppNotification(
        title: j['title'] ?? '',
        body: j['body'] ?? '',
        time: j['time'] ?? '',
        icon: switch (j['type']) {
          'tugas' => Icons.assignment_rounded,
          'nilai' => Icons.grade_rounded,
          'materi' => Icons.menu_book_rounded,
          'jadwal' => Icons.event_rounded,
          'ujian' => Icons.timer_rounded,
          'diskusi' => Icons.forum_rounded,
          _ => Icons.campaign_rounded,
        },
        read: j['read'] ?? false,
      );
}

/// Jumlah absen per status dalam satu semester (satu mapel / satu warga belajar).
class AttendanceCounts {
  final int hadir;
  final int izin;
  final int sakit;
  final int alpa;
  final int total;

  /// Persen hadir dari [total], null kalau belum ada pertemuan.
  final int? percent;

  const AttendanceCounts({
    this.hadir = 0,
    this.izin = 0,
    this.sakit = 0,
    this.alpa = 0,
    this.total = 0,
    this.percent,
  });

  factory AttendanceCounts.fromJson(Map<String, dynamic> j) => AttendanceCounts(
        hadir: j['hadir'] ?? 0,
        izin: j['izin'] ?? 0,
        sakit: j['sakit'] ?? 0,
        alpa: j['alpa'] ?? 0,
        total: j['total'] ?? 0,
        percent: j['percent'],
      );

  int of(String status) => switch (status) {
        'hadir' => hadir,
        'izin' => izin,
        'sakit' => sakit,
        'alpa' => alpa,
        _ => 0,
      };
}

/// Semester tahun ajaran, key mis. "2026-1" (2026/2027 Ganjil).
class SemesterInfo {
  final String key;
  final String label;
  final DateTime? start;
  final DateTime? end;

  const SemesterInfo({required this.key, required this.label, this.start, this.end});

  factory SemesterInfo.fromJson(Map<String, dynamic> j) => SemesterInfo(
        key: j['key'] ?? '',
        label: j['label'] ?? '',
        start: j['start'] == null ? null : DateTime.parse(j['start']),
        end: j['end'] == null ? null : DateTime.parse(j['end']),
      );

  static List<SemesterInfo> listFromJson(dynamic list) =>
      (list as List? ?? []).map((e) => SemesterInfo.fromJson(e as Map<String, dynamic>)).toList();
}

class CourseAttendance {
  final int courseId;
  final String courseName;
  final String icon;
  final String color;
  final AttendanceCounts counts;

  const CourseAttendance({
    required this.courseId,
    required this.courseName,
    this.icon = 'book',
    this.color = 'primary',
    required this.counts,
  });

  factory CourseAttendance.fromJson(Map<String, dynamic> j) => CourseAttendance(
        courseId: j['course_id'] ?? 0,
        courseName: j['course_name'] ?? '',
        icon: j['icon'] ?? 'book',
        color: j['color'] ?? 'primary',
        counts: AttendanceCounts.fromJson(j),
      );
}

/// Rekap kehadiran warga belajar per mapel dalam satu semester.
class AttendanceRecap {
  final SemesterInfo semester;
  final List<SemesterInfo> semesters;
  final List<CourseAttendance> courses;

  const AttendanceRecap({required this.semester, required this.semesters, required this.courses});

  factory AttendanceRecap.fromJson(Map<String, dynamic> j) => AttendanceRecap(
        semester: SemesterInfo.fromJson(j['semester']),
        semesters: SemesterInfo.listFromJson(j['semesters']),
        courses: (j['courses'] as List? ?? [])
            .map((e) => CourseAttendance.fromJson(e as Map<String, dynamic>))
            .toList(),
      );
}
