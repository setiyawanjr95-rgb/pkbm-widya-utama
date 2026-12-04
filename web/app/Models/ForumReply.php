<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

#[Fillable(['forum_topic_id', 'user_id', 'body', 'photo_path', 'is_answer'])]
class ForumReply extends Model
{
    protected function casts(): array
    {
        return ['is_answer' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::deleted(fn (self $r) => $r->photo_path && Storage::disk('public')->delete($r->photo_path));
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(ForumTopic::class, 'forum_topic_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
