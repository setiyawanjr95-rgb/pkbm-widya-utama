<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Semester tahun ajaran, dihitung otomatis dari tanggal:
 * Ganjil = 1 Juli - 31 Desember, Genap = 1 Januari - 30 Juni (tahun berikutnya).
 * Key "2026-1" = 2026/2027 Ganjil, "2026-2" = 2026/2027 Genap.
 */
final class Semester
{
    private function __construct(
        public readonly int $year,  // tahun awal tahun ajaran
        public readonly int $term,  // 1 = ganjil, 2 = genap
    ) {}

    public static function forDate(?Carbon $date = null): self
    {
        $date ??= now();

        return $date->month >= 7 ? new self($date->year, 1) : new self($date->year - 1, 2);
    }

    public static function current(): self
    {
        return self::forDate();
    }

    /** Key tidak valid / kosong = semester berjalan. */
    public static function fromKey(?string $key): self
    {
        if ($key && preg_match('/^(\d{4})-([12])$/', $key, $m)) {
            return new self((int) $m[1], (int) $m[2]);
        }

        return self::current();
    }

    public function key(): string
    {
        return "{$this->year}-{$this->term}";
    }

    public function label(): string
    {
        return $this->year.'/'.($this->year + 1).' '.($this->term === 1 ? 'Ganjil' : 'Genap');
    }

    public function start(): Carbon
    {
        return $this->term === 1
            ? Carbon::create($this->year, 7, 1)->startOfDay()
            : Carbon::create($this->year + 1, 1, 1)->startOfDay();
    }

    public function end(): Carbon
    {
        return $this->term === 1
            ? Carbon::create($this->year, 12, 31)->endOfDay()
            : Carbon::create($this->year + 1, 6, 30)->endOfDay();
    }

    public function previous(): self
    {
        return $this->term === 2 ? new self($this->year, 1) : new self($this->year - 1, 2);
    }

    /** Semester berjalan + beberapa semester sebelumnya: [key => label]. */
    public static function options(int $count = 6): array
    {
        $options = [];
        $s = self::current();
        for ($i = 0; $i < $count; $i++, $s = $s->previous()) {
            $options[$s->key()] = $s->label();
        }

        return $options;
    }

    public function toArray(): array
    {
        return [
            'key' => $this->key(),
            'label' => $this->label(),
            'start' => $this->start()->toDateString(),
            'end' => $this->end()->toDateString(),
        ];
    }
}
