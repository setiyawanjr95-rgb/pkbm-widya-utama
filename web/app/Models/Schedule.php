<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

#[Fillable(['course_id', 'date', 'start_time', 'end_time', 'tutor', 'room', 'meeting_url', 'track_attendance'])]
class Schedule extends Model
{
    /** Tombol "Hadir" sudah bisa ditekan sekian menit sebelum jadwal mulai. */
    public const CHECK_IN_EARLY_MINUTES = 15;

    protected function casts(): array
    {
        return ['date' => 'date', 'track_attendance' => 'boolean'];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function startsAt(): Carbon
    {
        return $this->date->copy()->setTimeFromTimeString($this->start_time);
    }

    public function endsAt(): Carbon
    {
        return $this->date->copy()->setTimeFromTimeString($this->end_time);
    }

    /** Absen "hadir" hanya dibuka dari 15 menit sebelum mulai sampai jadwal selesai. */
    public function isCheckInOpen(?Carbon $now = null): bool
    {
        $now ??= now();

        return $now->between($this->startsAt()->subMinutes(self::CHECK_IN_EARLY_MINUTES), $this->endsAt());
    }

    public function hasEnded(?Carbon $now = null): bool
    {
        return ($now ?? now())->greaterThan($this->endsAt());
    }

    /** Status absen seorang warga belajar: catatan absen, alpa kalau jadwal wajib absen sudah lewat, atau null. */
    public function statusFor(?Attendance $att, ?Carbon $now = null): ?string
    {
        return $att?->status ?? ($this->track_attendance && $this->hasEnded($now) ? 'alpa' : null);
    }
}
