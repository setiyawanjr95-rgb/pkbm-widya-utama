<?php

namespace App\Support;

use App\Models\Student;
use App\Models\StudentClassHistory;
use Illuminate\Support\Facades\DB;

/**
 * Kenaikan kelas akhir tahun ajaran. Untuk tiap warga belajar:
 * - naik: pindah ke kelas berikutnya di paket yang sama (kelas terakhir = lulus)
 * - tinggal: tetap di kelas yang sama
 * - lulus: akun dinonaktifkan, tanggal lulus dicatat
 * Riwayat tahun asal diberi hasil, riwayat tahun berikutnya dibuat untuk yang naik/tinggal.
 */
final class ClassPromotion
{
    /** Tahun ajaran yang biasanya diproses: tahun ajaran yang sedang/baru saja berakhir. */
    public static function defaultFromYear(): int
    {
        $s = Semester::current();

        return $s->term === 2 ? $s->year : $s->year - 1;
    }

    /** Hasil bawaan: kelas terakhir di paketnya = lulus, selain itu naik. */
    public static function defaultResult(Student $student): string
    {
        return Student::nextKelas($student->paket, $student->kelas) === null ? 'lulus' : 'naik';
    }

    /**
     * @param  array<int, string>  $decisions  id warga belajar => naik|tinggal|lulus
     * @return array{naik: int, tinggal: int, lulus: int}
     */
    public static function run(int $fromYear, array $decisions): array
    {
        $count = ['naik' => 0, 'tinggal' => 0, 'lulus' => 0];

        DB::transaction(function () use ($fromYear, $decisions, &$count) {
            $students = Student::whereKey(array_keys($decisions))->get();
            foreach ($students as $st) {
                $result = $decisions[$st->id];
                $done = StudentClassHistory::where('student_id', $st->id)->where('academic_year', $fromYear)
                    ->whereNotNull('result')->exists();
                // Sudah diproses untuk tahun ini (misalnya tombol ditekan dua kali): lewati.
                if (! isset($count[$result]) || $done) {
                    continue;
                }
                $next = Student::nextKelas($st->paket, $st->kelas);
                if ($result === 'naik' && $next === null) {
                    $result = 'lulus';
                }

                StudentClassHistory::updateOrCreate(
                    ['student_id' => $st->id, 'academic_year' => $fromYear],
                    ['paket' => $st->paket, 'kelas' => $st->kelas, 'result' => $result],
                );

                if ($result === 'lulus') {
                    $st->fill(['active' => false, 'graduated_at' => now()->toDateString()]);
                } else {
                    if ($result === 'naik') {
                        $st->kelas = $next;
                    }
                    StudentClassHistory::updateOrCreate(
                        ['student_id' => $st->id, 'academic_year' => $fromYear + 1],
                        ['paket' => $st->paket, 'kelas' => $st->kelas, 'result' => null],
                    );
                }
                // Tanpa event: riwayat sudah ditulis di atas untuk tahun yang benar.
                $st->saveQuietly();
                $count[$result]++;
            }
        });

        return $count;
    }
}
