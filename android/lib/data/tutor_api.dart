import 'package:file_picker/file_picker.dart';

import '../models/tutor_models.dart';
import 'repository.dart';

/// Client endpoint mode tutor (/api/tutor/*). Memakai [ApiRepository] yang sama
/// dengan mode siswa supaya token & penanganan error (401, pesan validasi) seragam.
class TutorApi {
  final ApiRepository _api;

  TutorApi(this._api);

  Future<List<T>> _list<T>(String path, T Function(Map<String, dynamic>) fromJson) async =>
      (await _api.get(path) as List).map((e) => fromJson(e as Map<String, dynamic>)).toList();

  static Map<String, String> _fields(Map<String, Object?> m) => {
        for (final e in m.entries)
          if (e.value != null) e.key: '${e.value}',
      };

  Future<TutorProfile> me() async => TutorProfile.fromJson(await _api.get('/tutor/me'));

  Future<List<TutorCourse>> courses() => _list('/tutor/courses', TutorCourse.fromJson);

  Future<List<TutorStudent>> students(int courseId) =>
      _list('/tutor/courses/$courseId/students', TutorStudent.fromJson);

  // ---------- Materi

  Future<List<TutorMaterial>> materials(int courseId) =>
      _list('/tutor/courses/$courseId/materials', TutorMaterial.fromJson);

  /// [materialId] null = buat baru di [courseId], selain itu ubah materi tersebut.
  Future<TutorMaterial> saveMaterial({
    required int courseId,
    int? materialId,
    required String title,
    required String type,
    required String description,
    String? url,
    int? durationMinutes,
    PlatformFile? file,
    PlatformFile? h5p,
  }) async {
    final data = await _api.upload(
      materialId == null ? '/tutor/courses/$courseId/materials' : '/tutor/materials/$materialId',
      _fields({
        'title': title,
        'type': type,
        'description': description,
        'url': url,
        'duration_minutes': durationMinutes,
      }),
      files: {
        if (file != null) 'file': file,
        if (h5p != null) 'h5p': h5p,
      },
      fallback: 'Gagal menyimpan materi',
    );
    return TutorMaterial.fromJson(data);
  }

  Future<void> deleteMaterial(int id) => _api.delete('/tutor/materials/$id');

  // ---------- Tugas

  Future<List<TutorAssignment>> assignments(int courseId) =>
      _list('/tutor/courses/$courseId/assignments', TutorAssignment.fromJson);

  Future<TutorAssignment> saveAssignment({
    required int courseId,
    int? assignmentId,
    required String title,
    required String instruction,
    required DateTime deadline,
    PlatformFile? file,
  }) async {
    final data = await _api.upload(
      assignmentId == null ? '/tutor/courses/$courseId/assignments' : '/tutor/assignments/$assignmentId',
      _fields({
        'title': title,
        'instruction': instruction,
        'deadline': deadline.toUtc().toIso8601String(),
      }),
      files: {if (file != null) 'file': file},
      fallback: 'Gagal menyimpan tugas',
    );
    return TutorAssignment.fromJson(data);
  }

  Future<void> deleteAssignment(int id) => _api.delete('/tutor/assignments/$id');

  Future<List<SubmissionRow>> submissions(int assignmentId) =>
      _list('/tutor/assignments/$assignmentId/submissions', SubmissionRow.fromJson);

  Future<void> grade(int submissionId, int score, String feedback) => _api.post(
      '/tutor/submissions/$submissionId/grade', _fields({'score': score, 'feedback': feedback}));

  // ---------- Jadwal & absen

  Future<List<TutorSchedule>> schedules() => _list('/tutor/schedules', TutorSchedule.fromJson);

  Future<AttendanceSheet> attendance(int scheduleId) async =>
      AttendanceSheet.fromJson(await _api.get('/tutor/schedules/$scheduleId/attendance'));

  /// [statuses]: id warga belajar -> hadir/izin/sakit/alpa. Hanya yang berubah perlu dikirim.
  Future<AttendanceSheet> saveAttendance(int scheduleId, Map<int, String> statuses) async =>
      AttendanceSheet.fromJson(await _api.post('/tutor/schedules/$scheduleId/attendance', {
        for (final e in statuses.entries) 'statuses[${e.key}]': e.value,
      }));

  /// Rekap absen per warga belajar untuk satu mapel; [semester] null = semester berjalan.
  Future<CourseAttendanceRecap> attendanceRecap(int courseId, {String? semester}) async =>
      CourseAttendanceRecap.fromJson(await _api.get('/tutor/courses/$courseId/attendance-recap'
          '${semester == null ? '' : '?semester=${Uri.encodeQueryComponent(semester)}'}'));

  // ---------- Pengumuman

  Future<List<TutorAnnouncement>> announcements() =>
      _list('/tutor/announcements', TutorAnnouncement.fromJson);

  /// [courseId] null = semua warga belajar (khusus admin).
  Future<void> createAnnouncement(String title, String body, int? courseId) => _api.post(
      '/tutor/announcements', _fields({'title': title, 'body': body, 'course_id': courseId}));

  Future<void> deleteAnnouncement(int id) => _api.delete('/tutor/announcements/$id');
}
