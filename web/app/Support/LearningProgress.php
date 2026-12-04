<?php

namespace App\Support;

use App\Models\Course;
use App\Models\Exam;
use App\Models\LearningMaterial;
use App\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Progres belajar per mapel: materi mana yang sudah selesai, mana yang terkunci (mapel berurutan),
 * dan rekap per warga belajar untuk tutor/admin.
 */
final class LearningProgress
{
    /** Id materi mapel ini yang sudah diselesaikan warga belajar. */
    public static function doneIds(Student $student, Course $course): Collection
    {
        return $student->completedMaterials()->where('learning_materials.course_id', $course->id)
            ->pluck('learning_materials.id');
    }

    /**
     * Materi yang terkunci di mapel berurutan: id materi => judul materi yang harus diselesaikan dulu.
     * Materi pertama yang belum selesai bisa dibuka; semua sesudahnya terkunci.
     *
     * @param  Collection<int, LearningMaterial>  $materials  sudah urut (sort, id)
     */
    public static function locks(Course $course, Collection $materials, Collection $doneIds): array
    {
        if (! $course->sequential) {
            return [];
        }
        $locks = [];
        $blocker = null;
        foreach ($materials as $m) {
            if ($blocker) {
                $locks[$m->id] = $blocker->title;
            } elseif (! $doneIds->contains($m->id)) {
                $blocker = $m;
            }
        }

        return $locks;
    }

    /** Judul materi yang harus diselesaikan dulu sebelum [$material] bisa dibuka; null = terbuka. */
    public static function blockerFor(Student $student, LearningMaterial $material): ?string
    {
        $course = $material->course;
        if (! $course->sequential) {
            return null;
        }

        return self::locks($course, $course->materials()->get(['id', 'course_id', 'title', 'sort']), self::doneIds($student, $course))[$material->id] ?? null;
    }

    /** Jumlah materi mapel ujian yang belum selesai (untuk syarat ujian). */
    public static function remainingFor(Student $student, Exam $exam): int
    {
        $total = LearningMaterial::where('course_id', $exam->course_id)->count();

        return max(0, $total - self::doneIds($student, $exam->course)->count());
    }

    /**
     * Rekap per warga belajar aktif di kelas mapel: materi selesai, persen, terakhir menyelesaikan.
     *
     * @return Collection<int, array{student: Student, done: Collection, count: int, percent: int, last: ?string}>
     */
    public static function forCourse(Course $course): Collection
    {
        $materialIds = $course->materials()->pluck('id');
        $rows = DB::table('material_completions')->whereIn('learning_material_id', $materialIds)
            ->get(['student_id', 'learning_material_id', 'created_at'])->groupBy('student_id');
        $total = $materialIds->count();

        return $course->students()->with('user:id,name')->get()->sortBy('user.name')->values()
            ->map(function (Student $s) use ($rows, $total) {
                $mine = $rows->get($s->id, collect());

                return [
                    'student' => $s,
                    'done' => $mine->pluck('learning_material_id'),
                    'count' => $mine->count(),
                    'percent' => $total ? (int) round($mine->count() / $total * 100) : 0,
                    'last' => $mine->max('created_at'),
                ];
            });
    }
}
