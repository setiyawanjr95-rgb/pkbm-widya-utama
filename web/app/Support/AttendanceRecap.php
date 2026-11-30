<?php

namespace App\Support;

use App\Models\Course;
use App\Models\Schedule;
use App\Models\Student;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Rekap absen per mata pelajaran dalam satu semester.
 * Satu pertemuan dihitung kalau sudah punya status: ada catatan absen, atau jadwal wajib absen
 * sudah selesai tanpa absen (= alpa). Jadwal yang belum selesai dan belum diabsen tidak dihitung.
 */
final class AttendanceRecap
{
    public const KEYS = ['hadir', 'izin', 'sakit', 'alpa'];

    /**
     * @param  Collection<int, Course>  $courses
     * @param  Student|null  $only  rekap satu warga belajar saja (untuk app warga belajar)
     * @return Collection<int, array{course: Course, students: Collection<int, array>}>
     */
    public static function build(Semester $semester, Collection $courses, ?Student $only = null, ?Carbon $now = null): Collection
    {
        $now ??= now();
        $schedules = Schedule::whereIn('course_id', $courses->pluck('id'))
            ->whereBetween('date', [$semester->start()->toDateString(), $semester->end()->toDateString()])
            ->with(['attendances' => fn ($q) => $only ? $q->where('student_id', $only->id) : $q])
            ->get()
            ->each(fn (Schedule $s) => $s->setRelation('attendances', $s->attendances->keyBy('student_id')))
            ->groupBy('course_id');

        $students = $only ? collect([$only]) : Student::where('active', true)
            ->whereIn('paket', $courses->pluck('paket')->unique())->with('user:id,name')->get()
            ->sortBy('user.name')->groupBy(fn (Student $s) => "{$s->paket}|{$s->kelas}");

        return $courses->map(function (Course $course) use ($schedules, $students, $only, $now) {
            $list = $schedules->get($course->id, collect());
            $group = $only ? $students : $students->get("{$course->paket}|{$course->kelas}", collect());

            return [
                'course' => $course,
                'meetings' => $list->filter(fn (Schedule $s) => $s->track_attendance && $s->hasEnded($now))->count(),
                'students' => $group->values()->map(fn (Student $st) => [
                    'student' => $st,
                    ...self::count($list, $st->id, $now),
                ]),
            ];
        })->values();
    }

    /** Jumlah per status + total pertemuan + persen hadir untuk satu warga belajar. */
    private static function count(Collection $schedules, int $studentId, Carbon $now): array
    {
        $counts = array_fill_keys(self::KEYS, 0);
        foreach ($schedules as $s) {
            $status = $s->statusFor($s->attendances->get($studentId), $now);
            if ($status !== null && isset($counts[$status])) {
                $counts[$status]++;
            }
        }
        $total = array_sum($counts);

        return [...$counts, 'total' => $total, 'percent' => $total ? (int) round($counts['hadir'] / $total * 100) : null];
    }
}
