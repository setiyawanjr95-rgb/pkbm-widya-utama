import 'package:flutter/material.dart';

import 'models.dart';

/// Model untuk mode tutor (akun tutor/admin), dari endpoint /api/tutor/*.

DateTime _date(dynamic v) => DateTime.tryParse('${v ?? ''}')?.toLocal() ?? DateTime.now();
DateTime? _dateOrNull(dynamic v) => v == null ? null : DateTime.tryParse('$v')?.toLocal();

class TutorProfile {
  final int id;
  final String role; // tutor / admin
  final String name;
  final String username;
  final String email;

  const TutorProfile(
      {required this.id, required this.role, required this.name, required this.username, required this.email});

  bool get isAdmin => role == 'admin';

  factory TutorProfile.fromJson(Map<String, dynamic> j) => TutorProfile(
        id: j['id'],
        role: j['role'] ?? 'tutor',
        name: j['name'] ?? '',
        username: j['username'] ?? '',
        email: j['email'] ?? '',
      );
}

class TutorCourse {
  final int id;
  final String name;
  final String group; // "Paket C · Kelas 12"
  final String description;
  final bool finished;
  final IconData icon;
  final Color color;
  final int totalSiswa;
  final int totalMateri;
  final int totalTugas;
  final int belumDinilai;

  const TutorCourse({
    required this.id,
    required this.name,
    required this.group,
    required this.description,
    required this.finished,
    required this.icon,
    required this.color,
    required this.totalSiswa,
    required this.totalMateri,
    required this.totalTugas,
    required this.belumDinilai,
  });

  factory TutorCourse.fromJson(Map<String, dynamic> j) => TutorCourse(
        id: j['id'],
        name: j['name'] ?? '',
        group: j['group'] ?? '',
        description: j['description'] ?? '',
        finished: j['finished'] == true,
        icon: iconFromKey(j['icon']),
        color: colorFromKey(j['color']),
        totalSiswa: j['total_siswa'] ?? 0,
        totalMateri: j['total_materi'] ?? 0,
        totalTugas: j['total_tugas'] ?? 0,
        belumDinilai: j['belum_dinilai'] ?? 0,
      );
}

class TutorStudent {
  final int id;
  final String name;
  final String nisn;
  final String phone;

  /// Progres materi mapel ini: jumlah selesai, total, persen.
  final int materialsDone;
  final int materialsTotal;
  final int progress;
  final DateTime? lastDoneAt;

  const TutorStudent({
    required this.id,
    required this.name,
    required this.nisn,
    required this.phone,
    this.materialsDone = 0,
    this.materialsTotal = 0,
    this.progress = 0,
    this.lastDoneAt,
  });

  factory TutorStudent.fromJson(Map<String, dynamic> j) => TutorStudent(
        id: j['id'],
        name: j['name'] ?? '',
        nisn: j['nisn'] ?? '',
        phone: j['phone'] ?? '',
        materialsDone: j['materials_done'] ?? 0,
        materialsTotal: j['materials_total'] ?? 0,
        progress: j['progress'] ?? 0,
        lastDoneAt: DateTime.tryParse('${j['last_done_at'] ?? ''}')?.toLocal(),
      );
}

class TutorMaterial {
  final int id;
  final int courseId;
  final String title;
  final String type; // pdf, video, quiz, h5p
  final String meta;
  final String description;
  final int sort;
  final String? url;
  final int? durationMinutes;
  final String? attachmentName;
  final String? attachmentSize;
  final String? fileUrl;
  final String? h5pUrl;
  final int doneCount;

  const TutorMaterial({
    required this.id,
    required this.courseId,
    required this.title,
    required this.type,
    required this.meta,
    required this.description,
    required this.sort,
    this.url,
    this.durationMinutes,
    this.attachmentName,
    this.attachmentSize,
    this.fileUrl,
    this.h5pUrl,
    this.doneCount = 0,
  });

  /// Link yang dibuka saat tutor mengecek materi.
  String? get previewUrl => type == 'video' ? url : (h5pUrl ?? fileUrl);

  factory TutorMaterial.fromJson(Map<String, dynamic> j) => TutorMaterial(
        id: j['id'],
        courseId: j['course_id'],
        title: j['title'] ?? '',
        type: j['type'] ?? 'pdf',
        meta: j['meta'] ?? '',
        description: j['description'] ?? '',
        sort: j['sort'] ?? 0,
        url: j['url'],
        durationMinutes: j['duration_minutes'],
        attachmentName: j['attachment_name'],
        attachmentSize: j['attachment_size'],
        fileUrl: j['file_url'],
        h5pUrl: j['h5p_url'],
        doneCount: j['done_count'] ?? 0,
      );
}

class TutorAssignment {
  final int id;
  final int courseId;
  final String courseName;
  final String title;
  final String instruction;
  final DateTime deadline;
  final String? attachmentName;
  final String? attachmentSize;
  final String? attachmentUrl;
  final int totalSiswa;
  final int dikumpulkan;
  final int belumDinilai;

  const TutorAssignment({
    required this.id,
    required this.courseId,
    required this.courseName,
    required this.title,
    required this.instruction,
    required this.deadline,
    this.attachmentName,
    this.attachmentSize,
    this.attachmentUrl,
    required this.totalSiswa,
    required this.dikumpulkan,
    required this.belumDinilai,
  });

  factory TutorAssignment.fromJson(Map<String, dynamic> j) => TutorAssignment(
        id: j['id'],
        courseId: j['course_id'],
        courseName: j['course_name'] ?? '',
        title: j['title'] ?? '',
        instruction: j['instruction'] ?? '',
        deadline: _date(j['deadline']),
        attachmentName: j['attachment_name'],
        attachmentSize: j['attachment_size'],
        attachmentUrl: j['attachment_url'],
        totalSiswa: j['total_siswa'] ?? 0,
        dikumpulkan: j['dikumpulkan'] ?? 0,
        belumDinilai: j['belum_dinilai'] ?? 0,
      );
}

class SubmissionInfo {
  final int id;
  final String fileName;
  final String fileSize;
  final String fileUrl;
  final DateTime submittedAt;
  final bool late;
  final int? score;
  final String? feedback;

  const SubmissionInfo({
    required this.id,
    required this.fileName,
    required this.fileSize,
    required this.fileUrl,
    required this.submittedAt,
    required this.late,
    this.score,
    this.feedback,
  });

  factory SubmissionInfo.fromJson(Map<String, dynamic> j) => SubmissionInfo(
        id: j['id'],
        fileName: j['file_name'] ?? '',
        fileSize: j['file_size'] ?? '',
        fileUrl: j['file_url'] ?? '',
        submittedAt: _date(j['submitted_at']),
        late: j['late'] == true,
        score: j['score'],
        feedback: j['feedback'],
      );
}

class SubmissionRow {
  final int studentId;
  final String name;
  final String nisn;
  final SubmissionInfo? submission;

  const SubmissionRow({required this.studentId, required this.name, required this.nisn, this.submission});

  factory SubmissionRow.fromJson(Map<String, dynamic> j) => SubmissionRow(
        studentId: j['student_id'],
        name: j['name'] ?? '',
        nisn: j['nisn'] ?? '',
        submission: j['submission'] == null ? null : SubmissionInfo.fromJson(j['submission']),
      );
}

class TutorSchedule {
  final int id;
  final int courseId;
  final String courseName;
  final String group;
  final DateTime date;
  final String time;
  final DateTime startAt;
  final DateTime endAt;
  final String room;
  final String? meetingUrl;
  final bool trackAttendance;
  final int totalSiswa;
  final int tercatat;
  final int hadir;

  const TutorSchedule({
    required this.id,
    required this.courseId,
    required this.courseName,
    required this.group,
    required this.date,
    required this.time,
    required this.startAt,
    required this.endAt,
    required this.room,
    this.meetingUrl,
    required this.trackAttendance,
    this.totalSiswa = 0,
    this.tercatat = 0,
    this.hadir = 0,
  });

  bool get isToday {
    final n = DateTime.now();
    return date.year == n.year && date.month == n.month && date.day == n.day;
  }

  bool get ended => DateTime.now().isAfter(endAt);

  factory TutorSchedule.fromJson(Map<String, dynamic> j) => TutorSchedule(
        id: j['id'],
        courseId: j['course_id'],
        courseName: j['course_name'] ?? '',
        group: j['group'] ?? '',
        date: _date(j['date']),
        time: j['time'] ?? '',
        startAt: _date(j['start_at']),
        endAt: _date(j['end_at']),
        room: j['room'] ?? '-',
        meetingUrl: j['meeting_url'],
        trackAttendance: j['track_attendance'] == true,
        totalSiswa: j['total_siswa'] ?? 0,
        tercatat: j['tercatat'] ?? 0,
        hadir: j['hadir'] ?? 0,
      );
}

class AttendanceRow {
  final int studentId;
  final String name;
  final String nisn;
  final String? status; // hadir, izin, sakit, alpa, null = belum
  final String? note;
  final String? source; // app = absen sendiri, tutor/admin = diisi
  final DateTime? checkedInAt;

  /// Kemiripan selfie dengan wajah acuan (0-1), null = tanpa selfie.
  final double? faceScore;

  const AttendanceRow({
    required this.studentId,
    required this.name,
    required this.nisn,
    this.status,
    this.note,
    this.source,
    this.checkedInAt,
    this.faceScore,
  });

  factory AttendanceRow.fromJson(Map<String, dynamic> j) => AttendanceRow(
        studentId: j['student_id'],
        name: j['name'] ?? '',
        nisn: j['nisn'] ?? '',
        status: j['status'],
        note: j['note'],
        source: j['source'],
        checkedInAt: _dateOrNull(j['checked_in_at']),
        faceScore: (j['face_score'] as num?)?.toDouble(),
      );
}

class AttendanceSheet {
  final TutorSchedule schedule;
  final List<AttendanceRow> students;

  const AttendanceSheet({required this.schedule, required this.students});

  factory AttendanceSheet.fromJson(Map<String, dynamic> j) => AttendanceSheet(
        schedule: TutorSchedule.fromJson(j),
        students: (j['students'] as List).map((e) => AttendanceRow.fromJson(e)).toList(),
      );
}

class TutorAnnouncement {
  final int id;
  final String title;
  final String body;
  final String target;
  final String author;
  final DateTime date;
  final bool canDelete;

  const TutorAnnouncement({
    required this.id,
    required this.title,
    required this.body,
    required this.target,
    required this.author,
    required this.date,
    required this.canDelete,
  });

  factory TutorAnnouncement.fromJson(Map<String, dynamic> j) => TutorAnnouncement(
        id: j['id'],
        title: j['title'] ?? '',
        body: j['body'] ?? '',
        target: j['target'] ?? '',
        author: j['author'] ?? '',
        date: _date(j['date']),
        canDelete: j['can_delete'] == true,
      );
}

class StudentAttendanceRow {
  final int studentId;
  final String name;
  final String nisn;
  final AttendanceCounts counts;

  const StudentAttendanceRow({
    required this.studentId,
    required this.name,
    required this.nisn,
    required this.counts,
  });

  factory StudentAttendanceRow.fromJson(Map<String, dynamic> j) => StudentAttendanceRow(
        studentId: j['student_id'],
        name: j['name'] ?? '',
        nisn: j['nisn'] ?? '',
        counts: AttendanceCounts.fromJson(j),
      );
}

/// Rekap absen semua warga belajar di satu mapel dalam satu semester.
class CourseAttendanceRecap {
  final SemesterInfo semester;
  final List<SemesterInfo> semesters;
  final int courseId;
  final String courseName;
  final String group;

  /// Jumlah jadwal wajib absen yang sudah selesai.
  final int meetings;
  final List<StudentAttendanceRow> students;

  const CourseAttendanceRecap({
    required this.semester,
    required this.semesters,
    required this.courseId,
    required this.courseName,
    required this.group,
    required this.meetings,
    required this.students,
  });

  factory CourseAttendanceRecap.fromJson(Map<String, dynamic> j) => CourseAttendanceRecap(
        semester: SemesterInfo.fromJson(j['semester']),
        semesters: SemesterInfo.listFromJson(j['semesters']),
        courseId: j['course_id'],
        courseName: j['course_name'] ?? '',
        group: j['group'] ?? '',
        meetings: j['meetings'] ?? 0,
        students: (j['students'] as List? ?? [])
            .map((e) => StudentAttendanceRow.fromJson(e as Map<String, dynamic>))
            .toList(),
      );
}
