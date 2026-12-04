import 'models.dart';

/// Nilai akhir satu mapel di rapor. Rata-rata kategori null = belum ada nilai.
class ReportCourse {
  final int courseId;
  final String courseName;
  final String? icon;
  final String? color;
  final int kkm;
  final int weightTugas;
  final int weightKuis;
  final int weightUjian;
  final num? tugas;
  final num? kuis;
  final num? ujian;
  final int? finalScore;
  final String? predicate;
  final String? predicateLabel;

  const ReportCourse({
    required this.courseId,
    required this.courseName,
    this.icon,
    this.color,
    required this.kkm,
    required this.weightTugas,
    required this.weightKuis,
    required this.weightUjian,
    this.tugas,
    this.kuis,
    this.ujian,
    this.finalScore,
    this.predicate,
    this.predicateLabel,
  });

  factory ReportCourse.fromJson(Map<String, dynamic> j) {
    final w = (j['weights'] as Map?) ?? const {};
    return ReportCourse(
      courseId: j['course_id'],
      courseName: j['course_name'] ?? '',
      icon: j['icon'],
      color: j['color'],
      kkm: j['kkm'] ?? 70,
      weightTugas: w['tugas'] ?? 0,
      weightKuis: w['kuis'] ?? 0,
      weightUjian: w['ujian'] ?? 0,
      tugas: j['tugas'],
      kuis: j['kuis'],
      ujian: j['ujian'],
      finalScore: j['final'],
      predicate: j['predicate'],
      predicateLabel: j['predicate_label'],
    );
  }
}

class ReportCardData {
  final SemesterInfo semester;
  final List<SemesterInfo> semesters;
  final List<ReportCourse> courses;
  final num? average;
  final int sakit;
  final int izin;
  final int alpa;
  final String? note;

  const ReportCardData({
    required this.semester,
    required this.semesters,
    required this.courses,
    this.average,
    this.sakit = 0,
    this.izin = 0,
    this.alpa = 0,
    this.note,
  });

  factory ReportCardData.fromJson(Map<String, dynamic> j) {
    final att = (j['attendance'] as Map?) ?? const {};
    return ReportCardData(
      semester: SemesterInfo.fromJson(j['semester']),
      semesters: SemesterInfo.listFromJson(j['semesters']),
      courses: [
        for (final c in (j['courses'] as List? ?? [])) ReportCourse.fromJson(c as Map<String, dynamic>),
      ],
      average: j['average'],
      sakit: att['sakit'] ?? 0,
      izin: att['izin'] ?? 0,
      alpa: att['alpa'] ?? 0,
      note: j['note'],
    );
  }
}
