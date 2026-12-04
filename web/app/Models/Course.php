<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'paket', 'kelas', 'tutor', 'tutor_id', 'description', 'icon', 'color', 'finished',
    'weight_tugas', 'weight_kuis', 'weight_ujian', 'kkm', 'sequential'])]
class Course extends Model
{
    public const ICONS = [
        'calculate' => 'Matematika', 'menu_book' => 'Bahasa / Buku', 'translate' => 'Bahasa Asing',
        'science' => 'IPA', 'public' => 'IPS / Geografi', 'flag' => 'Pancasila / PKn',
        'mosque' => 'Agama', 'palette' => 'Seni', 'computer' => 'Komputer', 'sports' => 'Olahraga',
        'work' => 'Keterampilan', 'book' => 'Umum',
    ];

    public const COLORS = ['primary' => 'Biru', 'success' => 'Hijau', 'danger' => 'Merah', 'warning' => 'Oranye'];

    protected function casts(): array
    {
        return [
            'finished' => 'boolean',
            'sequential' => 'boolean',
            'weight_tugas' => 'integer',
            'weight_kuis' => 'integer',
            'weight_ujian' => 'integer',
            'kkm' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // Nama tutor yang tampil di app ikut nama akun tutor kalau belum diisi manual.
        static::saving(function (self $c) {
            if ($c->tutor_id && (blank($c->tutor) || $c->isDirty('tutor_id') && ! $c->isDirty('tutor'))) {
                $c->tutor = $c->tutorUser?->name;
            }
        });
    }

    /** Akun tutor pengampu: bisa mengelola mapel ini lewat app. */
    public function tutorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tutor_id');
    }

    public function getLabelAttribute(): string
    {
        return "{$this->name} ({$this->paket} · {$this->kelas})";
    }

    public function forumTopics(): HasMany
    {
        return $this->hasMany(ForumTopic::class);
    }

    public function materials(): HasMany
    {
        return $this->hasMany(LearningMaterial::class)->orderBy('sort')->orderBy('id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class);
    }

    public function students()
    {
        return Student::query()->inGroup($this->paket, $this->kelas);
    }
}
