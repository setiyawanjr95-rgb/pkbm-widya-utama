<?php

namespace App\Filament\Resources\Attendances\Pages;

use App\Filament\Resources\Attendances\AttendanceResource;
use App\Models\Attendance;
use App\Models\Schedule;
use App\Models\Student;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;

class ManageAttendances extends ManageRecords
{
    protected static string $resource = AttendanceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label('Ekspor rekap')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->modalHeading('Ekspor rekap kehadiran (CSV, bisa dibuka di Excel)')
                ->schema([
                    DatePicker::make('month')->label('Bulan (pilih tanggal mana saja)')->required()->default(today()),
                    Select::make('kelas')->label('Kelas')->options(Student::kelasOptions())->placeholder('Semua kelas'),
                ])
                ->action(fn (array $data) => $this->exportRecap(Carbon::parse($data['month']), $data['kelas'] ?? null)),
            CreateAction::make()->label('Isi absensi')
                ->mutateDataUsing(fn (array $data) => [...$data, 'source' => 'admin', 'checked_in_at' => now()]),
        ];
    }

    /** Rekap per warga belajar: jadwal yang sudah lewat tanpa absen dihitung alpa. */
    private function exportRecap(Carbon $month, ?string $kelas)
    {
        $schedules = Schedule::with('course')
            ->whereBetween('date', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()])
            ->where('track_attendance', true)
            ->get()->filter(fn (Schedule $s) => $s->hasEnded());
        $records = Attendance::whereIn('schedule_id', $schedules->pluck('id'))->get()
            ->groupBy('student_id');

        $students = Student::where('active', true)->when($kelas, fn ($q) => $q->where('kelas', $kelas))
            ->with('user')->get()->sortBy(['paket', 'kelas', 'user.name']);

        $filename = 'rekap-absensi-'.$month->format('Y-m').($kelas ? '-'.str($kelas)->slug() : '').'.csv';

        return response()->streamDownload(function () use ($students, $schedules, $records) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM supaya Excel baca UTF-8
            fputcsv($out, ['Nama', 'NISN', 'Paket', 'Kelas', 'Jumlah jadwal', 'Hadir', 'Izin', 'Sakit', 'Alpa', '% Hadir'], ';');
            foreach ($students as $st) {
                $own = $schedules->filter(fn (Schedule $s) => $s->course->paket === $st->paket && $s->course->kelas === $st->kelas);
                $byStatus = ($records[$st->id] ?? collect())->whereIn('schedule_id', $own->pluck('id'))->countBy('status');
                $total = $own->count();
                $hadir = $byStatus['hadir'] ?? 0;
                $izin = $byStatus['izin'] ?? 0;
                $sakit = $byStatus['sakit'] ?? 0;
                fputcsv($out, [
                    $st->user->name, $st->nisn, $st->paket, $st->kelas, $total,
                    $hadir, $izin, $sakit, $total - $hadir - $izin - $sakit,
                    $total ? round($hadir / $total * 100).'%' : '-',
                ], ';');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
