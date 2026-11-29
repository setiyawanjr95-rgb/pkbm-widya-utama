<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'username', 'email', 'password', 'role'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLES = ['admin' => 'Admin', 'tutor' => 'Tutor', 'student' => 'Warga Belajar'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function student(): HasOne
    {
        return $this->hasOne(Student::class);
    }

    public function taughtCourses(): HasMany
    {
        return $this->hasMany(Course::class, 'tutor_id');
    }

    /** Mapel yang boleh dikelola di mode tutor app: admin semua mapel, tutor hanya yang diampu. */
    public function manageableCourses(): Builder
    {
        return Course::query()->when($this->role !== 'admin', fn ($q) => $q->where('tutor_id', $this->id));
    }

    public function isStaff(): bool
    {
        return in_array($this->role, ['admin', 'tutor'], true);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isStaff();
    }
}
