<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kelas satu warga belajar di satu tahun ajaran (2026 = 2026/2027) + hasil kenaikan kelasnya. */
#[Fillable(['student_id', 'academic_year', 'paket', 'kelas', 'result'])]
class StudentClassHistory extends Model
{
    public const RESULTS = ['naik' => 'Naik kelas', 'tinggal' => 'Tinggal kelas', 'lulus' => 'Lulus'];

    protected function casts(): array
    {
        return ['academic_year' => 'integer'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
