<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

#[Fillable(['course_id', 'user_id', 'title', 'body', 'photo_path', 'pinned', 'locked', 'last_activity_at'])]
class ForumTopic extends Model
{
    protected function casts(): array
    {
        return ['pinned' => 'boolean', 'locked' => 'boolean', 'last_activity_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $t) => $t->last_activity_at ??= now());
        // Hapus foto topik + foto semua balasannya (balasan ikut terhapus lewat cascade).
        static::deleting(function (self $t) {
            $paths = $t->replies()->whereNotNull('photo_path')->pluck('photo_path')->push($t->photo_path)->filter();
            $paths->isNotEmpty() && Storage::disk('public')->delete($paths->all());
        });
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function replies(): HasMany
    {
        return $this->hasMany(ForumReply::class)->orderBy('id');
    }
}
