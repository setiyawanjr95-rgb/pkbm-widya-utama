<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['title', 'body', 'paket', 'kelas', 'user_id', 'published_at'])]
class Announcement extends Model
{
    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::created(function (Announcement $a) {
            if ($a->published_at) {
                StudentNotification::broadcast(
                    Student::query()->inGroup($a->paket, $a->kelas)->pluck('id'), 'pengumuman', $a->title, str($a->body)->limit(120),
                );
            }
        });
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function scopeVisibleTo(Builder $query, Student $student): void
    {
        $query->whereNotNull('published_at')->where('published_at', '<=', now())
            ->where(fn ($q) => $q->whereNull('paket')->orWhere('paket', $student->paket))
            ->where(fn ($q) => $q->whereNull('kelas')->orWhere('kelas', $student->kelas));
    }
}
