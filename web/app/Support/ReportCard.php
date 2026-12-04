<?php

namespace App\Support;

use App\Models\Course;
use App\Models\Grade;
use App\Models\ReportNote;
use App\Models\Student;
use Illuminate\Support\Collection;

/**
 * Nilai akhir rapor per mapel dalam satu semester.
 * Tiap kategori (Tugas, Kuis, Ujian) dirata-rata, lalu digabung pakai bobot mapel.
 * Kategori yang belum punya nilai tidak dihitung: bobotnya dibagi ke kategori lain.
 * Nilai masuk semester sesuai tanggal pertama kali diberikan.
 */
final class ReportCard
{
    /** Kategori nilai => kolom bobot di tabel courses. */
    public const WEIGHTS = ['Tugas' => 'weight_tugas', 'Kuis' => 'weight_kuis', 'Ujian' => 'weight_ujian'];

    public const PREDICATES = [
        'A' => 'Sangat baik', 'B' => 'Baik', 'C' => 'Cukup', 'D' => 'Perlu bimbingan',
    ];

    /**
     * Nilai per mapel untuk semua warga belajar aktif di kelas mapel itu (atau satu warga belajar).
     *
     * @param  Collection<int, Course>  $courses
     * @param  Collection<int, Student>|null  $roster  warga belajar yang dihitung untuk semua mapel (default: aktif di kelas mapel)
     * @return Collection<int, array{course: Course, students: Collection<int, array>}>
     */
    public static function build(Semester $semester, Collection $courses, ?Student $only = null, ?Collection $roster = null): Collection
    {
        if ($only) {
            $roster = collect([$only]);
        }
        $grades = Grade::whereIn('course_id', $courses->pluck('id'))
            ->whereBetween('created_at', [$semester->start(), $semester->end()])
            ->when($roster, fn ($q) => $q->whereIn('student_id', $roster->pluck('id')))
            ->get(['student_id', 'course_id', 'category', 'score'])
            ->groupBy(fn (Grade $g) => "{$g->course_id}|{$g->student_id}");

        $students = $roster ? null : Student::where('active', true)
            ->whereIn('paket', $courses->pluck('paket')->unique())->with('user:id,name')->get()
            ->sortBy('user.name')->groupBy(fn (Student $s) => "{$s->paket}|{$s->kelas}");

        return $courses->map(fn (Course $course) => [
            'course' => $course,
            'students' => ($roster ?? $students->get("{$course->paket}|{$course->kelas}", collect()))
                ->values()
                ->map(fn (Student $st) => [
                    'student' => $st,
                    ...self::score($course, $grades->get("{$course->id}|{$st->id}", collect())),
                ]),
        ])->values();
    }

    /**
     * Rata-rata per kategori + nilai akhir berbobot + predikat.
     *
     * @param  Collection<int, Grade>  $grades  nilai satu warga belajar di satu mapel
     */
    public static function score(Course $course, Collection $grades): array
    {
        $avg = [];
        foreach (self::WEIGHTS as $category => $column) {
            $items = $grades->where('category', $category);
            $avg[strtolower($category)] = $items->isEmpty() ? null : round($items->avg('score'), 1);
        }

        $sum = $weight = 0;
        foreach (self::WEIGHTS as $category => $column) {
            $value = $avg[strtolower($category)];
            if ($value !== null && $course->{$column} > 0) {
                $sum += $value * $course->{$column};
                $weight += $course->{$column};
            }
        }
        $final = $weight ? (int) round($sum / $weight) : null;

        return [...$avg, 'final' => $final, 'predicate' => self::predicate($final, $course->kkm ?? 70),
            'count' => $grades->count()];
    }

    /** A >= 90, B >= 80, C >= KKM, D di bawah KKM. */
    public static function predicate(?int $score, int $kkm): ?string
    {
        return match (true) {
            $score === null => null,
            $score < $kkm => 'D',
            $score >= 90 => 'A',
            $score >= 80 => 'B',
            default => 'C',
        };
    }

    /**
     * Rapor lengkap satu warga belajar: nilai semua mapel, rata-rata, ketidakhadiran, catatan.
     *
     * @param  Collection<int, Course>|null  $courses  default semua mapel kelasnya
     */
    public static function forStudent(Semester $semester, Student $student, ?Collection $courses = null): array
    {
        $courses ??= $student->coursesIn($semester)->orderBy('name')->get();
        $rows = self::build($semester, $courses, $student)
            ->map(fn (array $r) => ['course' => $r['course'], ...collect($r['students']->first())->except('student')->all()]);
        $attendance = AttendanceRecap::build($semester, $courses, $student)
            ->reduce(function (array $carry, array $r) {
                $row = $r['students']->first();
                foreach (['sakit', 'izin', 'alpa'] as $k) {
                    $carry[$k] += $row[$k];
                }

                return $carry;
            }, ['sakit' => 0, 'izin' => 0, 'alpa' => 0]);
        $finals = $rows->pluck('final')->filter(fn ($v) => $v !== null);

        return [
            'student' => $student,
            'semester' => $semester,
            'rows' => $rows,
            'average' => $finals->isEmpty() ? null : round($finals->avg(), 1),
            'attendance' => $attendance,
            'note' => ReportNote::where('student_id', $student->id)->where('semester', $semester->key())->value('note'),
        ];
    }
}
