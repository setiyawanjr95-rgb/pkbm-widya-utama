<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu kali pengerjaan ujian. Waktu dihitung server: deadline_at = min(mulai + durasi, ujian ditutup).
 * Jawaban disimpan tiap soal; lewat deadline (plus toleransi jaringan) otomatis dikumpulkan.
 */
#[Fillable(['exam_id', 'student_id', 'started_at', 'deadline_at', 'submitted_at', 'layout', 'answers',
    'essay_points', 'score', 'face_score'])]
class ExamAttempt extends Model
{
    /** Toleransi jaringan: jawaban yang dikirim beberapa detik setelah waktu habis masih diterima. */
    public const GRACE_SECONDS = 30;

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'deadline_at' => 'datetime',
            'submitted_at' => 'datetime',
            'layout' => 'array',
            'answers' => 'array',
            'essay_points' => 'array',
            'score' => 'integer',
            'face_score' => 'float',
        ];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function isFinished(): bool
    {
        return $this->submitted_at !== null;
    }

    /** Masih boleh menyimpan jawaban (belum dikumpulkan dan waktu belum habis). */
    public function acceptsAnswers(): bool
    {
        return ! $this->isFinished() && now()->lte($this->deadline_at->copy()->addSeconds(self::GRACE_SECONDS));
    }

    /** Ada soal esai yang belum diberi poin oleh tutor. */
    public function needsGrading(): bool
    {
        $graded = array_keys($this->essay_points ?? []);

        return $this->exam->questions->contains(fn (ExamQuestion $q) => $q->isEssay() && ! in_array($q->id, $graded));
    }

    /** Poin yang didapat per soal (esai: dari tutor, null kalau belum dinilai). */
    public function pointsPerQuestion(): array
    {
        $answers = $this->answers ?? [];
        $essay = $this->essay_points ?? [];

        return $this->exam->questions->mapWithKeys(fn (ExamQuestion $q) => [
            $q->id => $q->isEssay() ? (isset($essay[$q->id]) ? (int) $essay[$q->id] : null) : $q->autoPoints($answers[$q->id] ?? null),
        ])->all();
    }

    /** Nilai 0-100; null kalau masih ada esai yang belum dinilai. */
    public function computeScore(): ?int
    {
        if ($this->needsGrading()) {
            return null;
        }
        $max = $this->exam->maxPoints();

        return $max ? (int) round(array_sum($this->pointsPerQuestion()) / $max * 100) : 0;
    }

    /** Kumpulkan (oleh warga belajar, atau otomatis saat waktu habis), lalu hitung nilai. */
    public function finalize(): void
    {
        if ($this->isFinished()) {
            return;
        }
        $this->submitted_at = now()->min($this->deadline_at);
        $this->score = $this->computeScore();
        $this->save();
        $this->syncGrade();
    }

    /** Tutor memberi poin esai, lalu nilai dihitung ulang. */
    public function gradeEssays(array $points): void
    {
        $this->essay_points = array_replace($this->essay_points ?? [], $points);
        $wasPending = $this->score === null;
        $this->score = $this->computeScore();
        $this->save();
        $this->syncGrade();

        if ($wasPending && $this->score !== null) {
            StudentNotification::create([
                'student_id' => $this->student_id, 'type' => 'nilai', 'title' => 'Ujian sudah dinilai',
                'body' => "{$this->exam->title}: nilai {$this->score}",
            ]);
        }
    }

    public function syncGrade(): void
    {
        self::syncGradeFor($this->exam, $this->student_id);
    }

    /** Rekap nilai memakai nilai terbaik dari semua percobaan yang sudah dinilai. */
    public static function syncGradeFor(Exam $exam, int $studentId): void
    {
        $best = self::where('exam_id', $exam->id)->where('student_id', $studentId)
            ->whereNotNull('submitted_at')->max('score');
        $key = ['student_id' => $studentId, 'source_type' => Exam::class, 'source_id' => $exam->id];

        if ($best === null) {
            Grade::where($key)->delete();

            return;
        }
        Grade::updateOrCreate($key, [
            'course_id' => $exam->course_id, 'category' => 'Ujian', 'title' => $exam->title, 'score' => $best,
        ]);
    }

    /** Kumpulkan otomatis semua pengerjaan yang waktunya sudah habis. */
    public static function finalizeExpired(): void
    {
        self::whereNull('submitted_at')
            ->where('deadline_at', '<', now()->subSeconds(self::GRACE_SECONDS))
            ->with('exam.questions')
            ->each(fn (self $a) => $a->finalize());
    }
}
