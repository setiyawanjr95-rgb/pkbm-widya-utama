import 'dart:convert';

import 'package:file_picker/file_picker.dart';
import 'package:flutter/widgets.dart';

import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';

import '../models/exam_models.dart';
import '../models/forum_models.dart';
import '../models/models.dart';
import '../models/report_models.dart';
import 'mock_data.dart';
import 'tutor_api.dart';

/// Kontrak data aplikasi. [ApiRepository] dipakai untuk server Laravel,
/// [MockRepository] untuk uji tampilan tanpa server (ubah [AppConfig.useMock]).
abstract class Repository {
  /// Login lalu simpan token; mengembalikan peran akun: student, tutor, atau admin.
  Future<String> login(String username, String password);
  Future<void> changePassword(String current, String password, String confirmation);
  Future<void> logout();
  Future<Student> currentStudent();
  Future<List<Course>> courses();
  Future<List<LearningMaterial>> materials(int courseId);
  Future<void> completeMaterial(int materialId);
  Future<List<QuizQuestion>> quiz(int materialId);
  Future<QuizResult> submitQuiz(int materialId, Map<int, int> answers);

  /// Skor akhir konten H5P (mentah dari xAPI), disimpan sebagai nilai Kuis (yang terbaik).
  Future<H5pResult> submitH5p(int materialId, num score, num max);
  Future<List<Assignment>> assignments();
  Future<List<Grade>> grades();
  Future<List<Schedule>> schedules();

  /// Absen: status hadir/izin/sakit; izin/sakit wajib [note], [proof] foto/PDF surat opsional.
  /// Hadir wajib [selfie] yang cocok dengan wajah acuan (lihat [enrollFace]).
  Future<Schedule> attend(int scheduleId, String status,
      {String? note, PlatformFile? proof, PlatformFile? selfie});

  /// Daftar wajah acuan (selfie + persetujuan), status jadi pending sampai disetujui admin.
  Future<Student> enrollFace(PlatformFile photo);

  /// Rekap kehadiran per mapel satu semester; [semester] null = semester berjalan.
  Future<AttendanceRecap> attendanceRecap({String? semester});

  /// Rapor: nilai akhir per mapel satu semester; [semester] null = semester berjalan.
  Future<ReportCardData> reportCard({String? semester});
  Future<List<Announcement>> announcements();
  Future<List<AppNotification>> notifications();

  /// Tenggat tugas + ujian, urut waktu (termasuk yang lewat 14 hari terakhir).
  Future<List<TimelineItem>> timeline();
  Future<void> markNotificationsRead();
  Future<void> submitAssignment(int assignmentId, PlatformFile file);

  /// Ujian berwaktu (CBT). Waktu & nilai dihitung server.
  Future<List<ExamInfo>> exams();

  /// Mulai ujian (atau lanjutkan yang sedang berjalan). [selfie] wajib kalau ujian minta verifikasi wajah.
  Future<ExamSession> startExam(int examId, {PlatformFile? selfie});
  Future<ExamSession> examAttempt(int attemptId);

  /// Simpan jawaban: id soal -> index pilihan / 'true'|'false' / teks.
  Future<void> saveExamAnswers(int attemptId, Map<int, String> answers);
  Future<ExamResult> submitExam(int attemptId, Map<int, String> answers);
  Future<ExamReview> examReview(int attemptId);
}

class AppConfig {
  /// true = pakai data dummy, false = pakai REST API Laravel.
  static const useMock = false;
  /// Bisa diganti saat development: --dart-define=API_URL=http://10.0.2.2:8000/api
  static const baseUrl =
      String.fromEnvironment('API_URL', defaultValue: 'https://pkbm.netwarga.my.id/api');

  static final navigatorKey = GlobalKey<NavigatorState>();

  /// Dipanggil saat token ditolak (401), diisi di main.dart untuk kembali ke layar login.
  static VoidCallback? onSessionExpired;

  /// Satu client HTTP dipakai bareng mode siswa & tutor supaya tokennya selalu sama.
  static final ApiRepository api = ApiRepository(baseUrl);

  static final Repository repository = useMock ? MockRepository() : api;

  /// Endpoint mode tutor (akun tutor/admin).
  static final TutorApi tutor = TutorApi(api);

  /// Peran yang tersimpan di perangkat. Selain 'student' berarti mode tutor.
  static Future<bool> isTutorMode() async =>
      ((await SharedPreferences.getInstance()).getString('role') ?? 'student') != 'student';
}

class MockRepository implements Repository {
  Future<T> _delay<T>(T value) =>
      Future.delayed(const Duration(milliseconds: 300), () => value);

  @override
  Future<String> login(String username, String password) {
    if (username.trim().isEmpty || password.isEmpty) {
      return Future.error('Username/NISN dan password wajib diisi');
    }
    return _delay('student');
  }

  @override
  Future<void> changePassword(String current, String password, String confirmation) =>
      _delay(null);

  @override
  Future<void> logout() => _delay(null);
  @override
  Future<Student> currentStudent() => _delay(MockData.student);
  @override
  Future<List<Course>> courses() => _delay(MockData.courses);
  @override
  Future<List<LearningMaterial>> materials(int courseId) =>
      _delay(MockData.materials.where((m) => m.courseId == courseId).toList());
  @override
  Future<void> completeMaterial(int materialId) => _delay(null);
  @override
  Future<List<QuizQuestion>> quiz(int materialId) => _delay(MockData.quiz);
  @override
  Future<QuizResult> submitQuiz(int materialId, Map<int, int> answers) {
    final correct =
        MockData.quiz.where((q) => answers[q.id] == MockData.quizAnswers[q.id]).length;
    return _delay(QuizResult(
        score: (correct / MockData.quiz.length * 100).round(),
        correct: correct,
        total: MockData.quiz.length));
  }

  @override
  Future<List<Assignment>> assignments() => _delay(MockData.assignments);
  @override
  Future<List<Grade>> grades() => _delay(MockData.grades);
  @override
  Future<H5pResult> submitH5p(int materialId, num score, num max) {
    final pct = (score / max * 100).round();
    return _delay(H5pResult(score: pct, best: pct));
  }
  @override
  Future<List<Schedule>> schedules() => _delay(MockData.schedules);
  @override
  Future<Student> enrollFace(PlatformFile photo) => _delay(MockData.student);
  @override
  Future<Schedule> attend(int scheduleId, String status,
      {String? note, PlatformFile? proof, PlatformFile? selfie}) {
    final s = MockData.schedules.firstWhere((e) => e.id == scheduleId);
    return _delay(Schedule(
        id: s.id, date: s.date, courseName: s.courseName, time: s.time, tutor: s.tutor,
        room: s.room, meetingUrl: s.meetingUrl, attendanceStatus: status,
        checkedInAt: DateTime.now()));
  }
  @override
  Future<AttendanceRecap> attendanceRecap({String? semester}) => _delay(const AttendanceRecap(
        semester: SemesterInfo(key: '2026-1', label: '2026/2027 Ganjil'),
        semesters: [SemesterInfo(key: '2026-1', label: '2026/2027 Ganjil')],
        courses: [
          CourseAttendance(
              courseId: 1,
              courseName: 'Matematika',
              counts: AttendanceCounts(hadir: 8, izin: 1, alpa: 1, total: 10, percent: 80)),
        ],
      ));
  @override
  Future<ReportCardData> reportCard({String? semester}) => _delay(const ReportCardData(
        semester: SemesterInfo(key: '2026-1', label: '2026/2027 Ganjil'),
        semesters: [SemesterInfo(key: '2026-1', label: '2026/2027 Ganjil')],
        courses: [
          ReportCourse(
              courseId: 1, courseName: 'Matematika', kkm: 70, weightTugas: 30, weightKuis: 20,
              weightUjian: 50, tugas: 85, kuis: 70, ujian: 90, finalScore: 85, predicate: 'B',
              predicateLabel: 'Baik'),
        ],
        average: 85,
      ));
  @override
  Future<List<Announcement>> announcements() => _delay(MockData.announcements);
  @override
  Future<List<AppNotification>> notifications() => _delay(MockData.notifications);
  @override
  Future<List<TimelineItem>> timeline() => _delay([
        for (final a in MockData.assignments)
          TimelineItem(
              type: 'tugas',
              id: a.id,
              courseId: a.courseId,
              courseName: a.courseName,
              title: a.title,
              dueAt: a.deadline,
              status: a.status == TaskStatus.belum ? 'menunggu' : 'selesai'),
      ]);
  @override
  Future<void> markNotificationsRead() => _delay(null);
  @override
  Future<void> submitAssignment(int assignmentId, PlatformFile file) =>
      Future.delayed(const Duration(seconds: 1));

  static const _mockExam = ExamSession(
    attemptId: 1,
    title: 'Ujian Tengah Semester',
    courseName: 'Matematika',
    remainingSeconds: 1800,
    questions: [
      ExamQuestionItem(id: 1, type: 'pg', question: '2 + 3 = ?', points: 1, options: [
        ExamOption('0', '4'), ExamOption('1', '5'), ExamOption('2', '6'),
      ]),
      ExamQuestionItem(id: 2, type: 'bs', question: 'Matahari terbit di timur.', points: 1, options: [
        ExamOption('true', 'Benar'), ExamOption('false', 'Salah'),
      ]),
      ExamQuestionItem(id: 3, type: 'isian', question: 'Ibu kota Indonesia adalah ...', points: 1, options: []),
      ExamQuestionItem(id: 4, type: 'esai', question: 'Jelaskan manfaat belajar.', points: 2, options: []),
    ],
  );

  @override
  Future<List<ExamInfo>> exams() => _delay([
        ExamInfo(
            id: 1, courseName: 'Matematika', title: 'Ujian Tengah Semester', description: '',
            opensAt: DateTime.now().subtract(const Duration(hours: 1)),
            closesAt: DateTime.now().add(const Duration(hours: 3)),
            durationMinutes: 30, questionCount: 4, maxAttempts: 1, attemptsUsed: 0,
            requireFace: false, status: 'dibuka', canStart: true),
      ]);
  @override
  Future<ExamSession> startExam(int examId, {PlatformFile? selfie}) => _delay(_mockExam);
  @override
  Future<ExamSession> examAttempt(int attemptId) => _delay(_mockExam);
  @override
  Future<void> saveExamAnswers(int attemptId, Map<int, String> answers) => _delay(null);
  @override
  Future<ExamResult> submitExam(int attemptId, Map<int, String> answers) =>
      _delay(const ExamResult(attemptId: 1, title: 'Ujian Tengah Semester', waitingGrading: true));
  @override
  Future<ExamReview> examReview(int attemptId) => _delay(const ExamReview(
      result: ExamResult(attemptId: 1, title: 'Ujian Tengah Semester', score: 80), items: []));
}

/// Client REST untuk backend Laravel (Sanctum token, response dibungkus "data").
class ApiRepository implements Repository {
  final String baseUrl;
  String? _token;

  ApiRepository(this.baseUrl);

  static const _timeout = Duration(seconds: 30);

  Future<Map<String, String>> _headers() async {
    _token ??= (await SharedPreferences.getInstance()).getString('token');
    return {
      'Accept': 'application/json',
      if (_token != null) 'Authorization': 'Bearer $_token',
    };
  }

  /// Ambil pesan error dari Laravel (validasi 422 / abort) supaya tampil rapi di app.
  Future<Never> _fail(http.Response res, String fallback) async {
    if (res.statusCode == 401) {
      _token = null;
      final prefs = await SharedPreferences.getInstance();
      await prefs.remove('token');
      await prefs.remove('logged_in');
      await prefs.remove('role');
      AppConfig.onSessionExpired?.call();
      throw 'Sesi habis, silakan keluar lalu login ulang';
    }
    try {
      final message = jsonDecode(res.body)['message'];
      if (message is String && message.isNotEmpty) throw message;
    } on FormatException {
      // body bukan JSON
    }
    throw '$fallback (${res.statusCode})';
  }

  Future<dynamic> _send(Future<http.Response> Function(Map<String, String>) request,
      String fallback) async {
    final http.Response res;
    try {
      res = await request(await _headers()).timeout(_timeout);
    } on Exception {
      throw 'Tidak bisa terhubung ke server, periksa koneksi internet';
    }
    if (res.statusCode >= 400) await _fail(res, fallback);
    return jsonDecode(res.body);
  }

  Future<dynamic> _get(String path) async =>
      (await _send((h) => http.get(Uri.parse('$baseUrl$path'), headers: h),
          'Gagal memuat data'))['data'];

  Future<dynamic> _post(String path, [Map<String, String>? body]) async =>
      (await _send((h) => http.post(Uri.parse('$baseUrl$path'), headers: h, body: body),
          'Gagal mengirim data'))['data'];

  // Dipakai TutorApi (mode tutor), isinya "data" dari response.
  Future<dynamic> get(String path) => _get(path);
  Future<dynamic> post(String path, [Map<String, String>? body]) => _post(path, body);
  Future<dynamic> delete(String path) async =>
      (await _send((h) => http.delete(Uri.parse('$baseUrl$path'), headers: h),
          'Gagal menghapus data'))['data'];

  /// POST multipart (form + file). [files]: nama field -> file dari FilePicker.
  Future<dynamic> upload(String path, Map<String, String> fields,
      {Map<String, PlatformFile> files = const {}, String fallback = 'Gagal mengirim data'}) async {
    final req = http.MultipartRequest('POST', Uri.parse('$baseUrl$path'))
      ..headers.addAll(await _headers())
      ..fields.addAll(fields);
    for (final e in files.entries) {
      req.files.add(await _multipart(e.key, e.value));
    }
    final http.Response res;
    try {
      res = await http.Response.fromStream(await req.send().timeout(const Duration(minutes: 5)));
    } on Exception {
      throw 'Tidak bisa terhubung ke server, periksa koneksi internet';
    }
    if (res.statusCode >= 400) await _fail(res, fallback);
    return jsonDecode(res.body)['data'];
  }

  /// Di web file tidak punya path, jadi kirim isinya (bytes); di HP kirim dari path.
  static Future<http.MultipartFile> _multipart(String field, PlatformFile f) async =>
      f.bytes != null
          ? http.MultipartFile.fromBytes(field, f.bytes!, filename: f.name)
          : await http.MultipartFile.fromPath(field, f.path!, filename: f.name);

  Future<List<T>> _list<T>(String path, T Function(Map<String, dynamic>) fromJson) async =>
      (await _get(path) as List).map((e) => fromJson(e as Map<String, dynamic>)).toList();

  @override
  Future<String> login(String username, String password) async {
    if (username.trim().isEmpty || password.isEmpty) {
      throw 'Username/NISN dan password wajib diisi';
    }
    final body = await _send(
      (h) => http.post(Uri.parse('$baseUrl/login'),
          headers: h, body: {'username': username.trim(), 'password': password}),
      'Login gagal, periksa NISN dan password',
    );
    _token = body['token'];
    final role = '${body['user']['role'] ?? 'student'}';
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('token', _token!);
    await prefs.setString('role', role);
    return role;
  }

  @override
  Future<void> changePassword(String current, String password, String confirmation) => _post(
      '/password',
      {'current_password': current, 'password': password, 'password_confirmation': confirmation});

  @override
  Future<void> logout() async {
    try {
      await _post('/logout');
    } catch (_) {
      // token mungkin sudah tidak berlaku, tetap hapus di perangkat
    }
    _token = null;
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove('token');
    await prefs.remove('role');
  }

  @override
  Future<Student> currentStudent() async => Student.fromJson(await _get('/me'));
  @override
  Future<List<Course>> courses() => _list('/courses', Course.fromJson);
  @override
  Future<List<LearningMaterial>> materials(int courseId) =>
      _list('/courses/$courseId/materials', LearningMaterial.fromJson);
  @override
  Future<void> completeMaterial(int materialId) => _post('/materials/$materialId/complete');

  @override
  Future<List<QuizQuestion>> quiz(int materialId) async {
    final data = await _get('/materials/$materialId/quiz');
    return (data['questions'] as List)
        .map((e) => QuizQuestion.fromJson(e as Map<String, dynamic>))
        .toList();
  }

  @override
  Future<QuizResult> submitQuiz(int materialId, Map<int, int> answers) async {
    final data = await _post('/materials/$materialId/quiz', {
      for (final e in answers.entries) 'answers[${e.key}]': '${e.value}',
    });
    return QuizResult(
        score: data['score'],
        correct: data['correct'],
        total: data['total'],
        passed: data['passed'] ?? true,
        minScore: data['min_score']);
  }

  @override
  Future<H5pResult> submitH5p(int materialId, num score, num max) async {
    final data = await _post('/materials/$materialId/h5p-result', {'score': '$score', 'max': '$max'});
    return H5pResult(
        score: data['score'], best: data['best'], passed: data['passed'] ?? true, minScore: data['min_score']);
  }

  @override
  Future<List<Assignment>> assignments() => _list('/assignments', Assignment.fromJson);
  @override
  Future<List<Grade>> grades() => _list('/grades', Grade.fromJson);
  @override
  Future<List<Schedule>> schedules() => _list('/schedules', Schedule.fromJson);

  @override
  Future<Student> enrollFace(PlatformFile photo) async {
    final req = http.MultipartRequest('POST', Uri.parse('$baseUrl/face'))
      ..headers.addAll(await _headers())
      ..fields['consent'] = '1'
      ..files.add(await _multipart('photo', photo));
    final http.Response res;
    try {
      res = await http.Response.fromStream(await req.send().timeout(const Duration(minutes: 2)));
    } on Exception {
      throw 'Tidak bisa terhubung ke server, periksa koneksi internet';
    }
    if (res.statusCode >= 400) await _fail(res, 'Gagal mengirim foto wajah');
    return Student.fromJson(jsonDecode(res.body)['data']);
  }

  @override
  Future<Schedule> attend(int scheduleId, String status,
      {String? note, PlatformFile? proof, PlatformFile? selfie}) async {
    final req = http.MultipartRequest('POST', Uri.parse('$baseUrl/schedules/$scheduleId/attendance'))
      ..headers.addAll(await _headers())
      ..fields['status'] = status;
    if (note != null && note.trim().isNotEmpty) req.fields['note'] = note.trim();
    if (proof != null) req.files.add(await _multipart('proof', proof));
    if (selfie != null) req.files.add(await _multipart('selfie', selfie));
    final http.Response res;
    try {
      res = await http.Response.fromStream(await req.send().timeout(const Duration(minutes: 2)));
    } on Exception {
      throw 'Tidak bisa terhubung ke server, periksa koneksi internet';
    }
    if (res.statusCode >= 400) await _fail(res, 'Gagal mengirim absen');
    return Schedule.fromJson(jsonDecode(res.body)['data']);
  }
  @override
  Future<AttendanceRecap> attendanceRecap({String? semester}) async => AttendanceRecap.fromJson(
      await _get('/attendance-recap${semester == null ? '' : '?semester=${Uri.encodeQueryComponent(semester)}'}'));
  @override
  Future<ReportCardData> reportCard({String? semester}) async => ReportCardData.fromJson(
      await _get('/report-card${semester == null ? '' : '?semester=${Uri.encodeQueryComponent(semester)}'}'));
  @override
  Future<List<Announcement>> announcements() =>
      _list('/announcements', Announcement.fromJson);
  @override
  Future<List<TimelineItem>> timeline() => _list('/timeline', TimelineItem.fromJson);

  @override
  Future<List<AppNotification>> notifications() =>
      _list('/notifications', AppNotification.fromJson);
  @override
  Future<void> markNotificationsRead() => _post('/notifications/read');

  @override
  Future<void> submitAssignment(int assignmentId, PlatformFile file) async {
    final req = http.MultipartRequest(
        'POST', Uri.parse('$baseUrl/assignments/$assignmentId/submit'))
      ..headers.addAll(await _headers())
      ..files.add(await _multipart('file', file));
    final http.Response res;
    try {
      res = await http.Response.fromStream(await req.send().timeout(const Duration(minutes: 3)));
    } on Exception {
      throw 'Tidak bisa terhubung ke server, periksa koneksi internet';
    }
    if (res.statusCode >= 400) await _fail(res, 'Gagal mengirim tugas');
  }

  Map<String, String> _answerFields(Map<int, String> answers) =>
      {for (final e in answers.entries) 'answers[${e.key}]': e.value};

  @override
  Future<List<ExamInfo>> exams() => _list('/exams', ExamInfo.fromJson);

  @override
  Future<ExamSession> startExam(int examId, {PlatformFile? selfie}) async => ExamSession.fromJson(
      await upload('/exams/$examId/start', const {},
          files: {if (selfie != null) 'selfie': selfie}, fallback: 'Gagal memulai ujian'));

  @override
  Future<ExamSession> examAttempt(int attemptId) async =>
      ExamSession.fromJson(await _get('/exam-attempts/$attemptId'));

  @override
  Future<void> saveExamAnswers(int attemptId, Map<int, String> answers) =>
      _post('/exam-attempts/$attemptId/answers', _answerFields(answers));

  @override
  Future<ExamResult> submitExam(int attemptId, Map<int, String> answers) async =>
      ExamResult.fromJson(await _post('/exam-attempts/$attemptId/submit', _answerFields(answers)));

  @override
  Future<ExamReview> examReview(int attemptId) async =>
      ExamReview.fromJson(await _get('/exam-attempts/$attemptId/review'));
}
