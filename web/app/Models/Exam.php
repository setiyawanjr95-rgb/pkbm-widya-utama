<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Ujian berwaktu (CBT). Nilai dihitung server, masuk rekap nilai kategori Ujian (percobaan terbaik). */
#[Fillable(['course_id', 'title', 'description', 'opens_at', 'closes_at', 'duration_minutes', 'max_attempts',
    'shuffle_questions', 'shuffle_options', 'show_score', 'review_after_close', 'require_face', 'require_materials', 'published'])]
class Exam extends Model
{
    protected function casts(): array
    {
        return [
            'opens_at' => 'datetime',
            'closes_at' => 'datetime',
            'duration_minutes' => 'integer',
            'max_attempts' => 'integer',
            'shuffle_questions' => 'boolean',
            'shuffle_options' => 'boolean',
            'show_score' => 'boolean',
            'review_after_close' => 'boolean',
            'require_face' => 'boolean',
            'require_materials' => 'boolean',
            'published' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Pengerjaan ikut terhapus (cascade), nilainya di rekap juga.
        static::deleted(fn (Exam $e) => Grade::where('source_type', self::class)->where('source_id', $e->id)->delete());
        // Warga belajar dikabari sekali, saat ujian pertama kali diterbitkan.
        static::created(fn (Exam $e) => $e->published && $e->notifyStudents());
        static::updated(fn (Exam $e) => $e->published && $e->wasChanged('published') && $e->notifyStudents());
    }

    private function notifyStudents(): void
    {
        StudentNotification::broadcast(
            $this->course->students()->pluck('id'), 'ujian', 'Ujian baru',
            "{$this->course->name}: {$this->title}, dibuka {$this->opens_at->translatedFormat('d M Y H:i')}"
            ." s/d {$this->closes_at->translatedFormat('d M Y H:i')}",
        );
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(ExamQuestion::class)->orderBy('sort')->orderBy('id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(ExamAttempt::class);
    }

    public function isOpen(?CarbonInterface $now = null): bool
    {
        $now ??= now();

        return $this->published && $now->gte($this->opens_at) && $now->lt($this->closes_at);
    }

    public function hasClosed(?CarbonInterface $now = null): bool
    {
        return ($now ?? now())->gte($this->closes_at);
    }

    public function maxPoints(): int
    {
        return (int) $this->questions->sum('points');
    }
}
