<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/** Hapus foto selfie absen yang sudah lewat masa simpan. Skor kemiripan tetap disimpan. */
class PruneAttendanceSelfies extends Command
{
    protected $signature = 'attendance:prune-selfies {--days=90 : Simpan selfie selama sekian hari}';

    protected $description = 'Hapus foto selfie absen yang lebih lama dari batas hari';

    public function handle(): int
    {
        $count = 0;
        Attendance::whereNotNull('selfie_path')
            ->where('created_at', '<', now()->subDays((int) $this->option('days')))
            ->chunkById(200, function ($rows) use (&$count) {
                foreach ($rows as $att) {
                    Storage::disk('local')->delete($att->selfie_path);
                    $att->update(['selfie_path' => null]);
                    $count++;
                }
            });
        $this->info("{$count} selfie dihapus.");

        return self::SUCCESS;
    }
}
