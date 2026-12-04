<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['exam_id', 'type', 'question', 'options', 'answer', 'points', 'sort'])]
class ExamQuestion extends Model
{
    public const TYPES = [
        'pg' => 'Pilihan ganda',
        'bs' => 'Benar / Salah',
        'isian' => 'Isian singkat',
        'esai' => 'Esai (dinilai tutor)',
    ];

    protected function casts(): array
    {
        return ['options' => 'array', 'answer' => 'json', 'points' => 'integer'];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function isEssay(): bool
    {
        return $this->type === 'esai';
    }

    /** Poin otomatis untuk jawaban [$given]; null untuk esai (dinilai tutor). */
    public function autoPoints(mixed $given): ?int
    {
        if ($this->isEssay()) {
            return null;
        }
        if ($given === null || $given === '') {
            return 0;
        }

        $correct = match ($this->type) {
            'pg' => is_numeric($given) && (int) $given === (int) $this->answer,
            'bs' => self::toBool($given) === (bool) $this->answer,
            'isian' => collect((array) $this->answer)
                ->map(fn ($a) => self::normalize((string) $a))
                ->contains(self::normalize((string) $given)),
            default => false,
        };

        return $correct ? $this->points : 0;
    }

    /** Jawaban benar dalam bentuk yang bisa dibaca (untuk review & panel). */
    public function answerLabel(): string
    {
        return match ($this->type) {
            'pg' => ($this->options[(int) $this->answer] ?? '-'),
            'bs' => $this->answer ? 'Benar' : 'Salah',
            'isian' => implode(' / ', (array) $this->answer),
            default => '-',
        };
    }

    /** Jawaban warga belajar dalam bentuk yang bisa dibaca. */
    public function givenLabel(mixed $given): string
    {
        if ($given === null || $given === '') {
            return '(kosong)';
        }

        return match ($this->type) {
            'pg' => $this->options[(int) $given] ?? '(kosong)',
            'bs' => self::toBool($given) ? 'Benar' : 'Salah',
            default => (string) $given,
        };
    }

    public static function toBool(mixed $v): bool
    {
        return in_array($v, [true, 1, '1', 'true', 'benar'], true);
    }

    /** Isian dibandingkan tanpa beda huruf besar/kecil, spasi berlebih, dan tanda baca di ujung. */
    public static function normalize(string $s): string
    {
        return trim(preg_replace('/\s+/u', ' ', mb_strtolower(trim($s, " \t\n\r\0\x0B.,;:!?"))));
    }
}
