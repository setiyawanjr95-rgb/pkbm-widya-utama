<?php

namespace App\Models;

use App\Support\H5pPackage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

#[Fillable(['course_id', 'title', 'type', 'description', 'file_path', 'file_name', 'file_size', 'url', 'duration_minutes', 'sort', 'h5p_file', 'min_score'])]
class LearningMaterial extends Model
{
    public const TYPES = ['pdf' => 'PDF / Dokumen', 'video' => 'Video', 'quiz' => 'Kuis', 'h5p' => 'Interaktif (H5P)'];

    protected function casts(): array
    {
        return ['min_score' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $m) {
            if ($m->isDirty('file_path')) {
                if ($old = $m->getOriginal('file_path')) {
                    Storage::disk('public')->delete($old);
                }
                $m->file_size = $m->file_path ? Storage::disk('public')->size($m->file_path) : null;
            }
        });
        // Paket H5P: tiap ganti file, bongkar ulang dan hapus hasil bongkar lama
        static::saving(function (self $m) {
            if (! $m->isDirty('h5p_file')) {
                return;
            }
            $oldFile = $m->getOriginal('h5p_file');
            $oldDir = $m->getOriginal('h5p_dir');
            $m->h5p_dir = $m->h5p_main = null;
            if ($m->h5p_file) {
                $info = H5pPackage::extract(Storage::disk('local')->path($m->h5p_file));
                $m->h5p_dir = $info['dir'];
                $m->h5p_main = $info['main'];
            }
            $oldFile && Storage::disk('local')->delete($oldFile);
            $oldDir && Storage::disk('public')->deleteDirectory($oldDir);
        });
        static::deleted(function (self $m) {
            $m->file_path && Storage::disk('public')->delete($m->file_path);
            $m->h5p_file && Storage::disk('local')->delete($m->h5p_file);
            $m->h5p_dir && Storage::disk('public')->deleteDirectory($m->h5p_dir);
        });
        static::created(function (LearningMaterial $m) {
            StudentNotification::broadcast(
                $m->course->students()->pluck('id'), 'materi', 'Materi baru', "{$m->course->name}: {$m->title}",
            );
        });
    }

    /**
     * Selesai lewat nilai, bukan tombol "Tandai selesai": kuis selalu, H5P kalau diberi nilai minimal.
     * H5P tanpa nilai minimal (presentasi, flashcard) tetap selesai saat dibuka.
     */
    public function completesByScore(): bool
    {
        return $this->type === 'quiz' || ($this->type === 'h5p' && $this->min_score !== null);
    }

    /** Nilai [$score] cukup untuk dihitung selesai (tanpa nilai minimal = asal dikerjakan). */
    public function passes(int $score): bool
    {
        return $this->min_score === null || $score >= $this->min_score;
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** Warga belajar yang sudah menyelesaikan materi ini. */
    public function completions(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'material_completions')->withTimestamps();
    }

    public function questions(): HasMany
    {
        return $this->hasMany(QuizQuestion::class)->orderBy('sort')->orderBy('id');
    }

    /** Teks kecil di bawah judul, contoh "PDF · 2.4 MB" atau "Kuis · 10 soal". */
    public function meta(): string
    {
        $meta = match ($this->type) {
            'video' => 'Video'.($this->duration_minutes ? " · {$this->duration_minutes} menit" : ''),
            'quiz' => 'Kuis · '.$this->questions()->count().' soal',
            'h5p' => 'Interaktif',
            default => 'PDF'.($this->file_size ? ' · '.format_bytes($this->file_size) : ''),
        };

        return $this->type !== 'h5p' && $this->h5p_dir ? "$meta · Interaktif" : $meta;
    }

    public function hasH5p(): bool
    {
        return $this->h5p_dir !== null;
    }
}
