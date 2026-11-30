<?php

namespace App\Filament\Pages;

use App\Models\Course;
use App\Models\Student;
use App\Support\AttendanceRecap as Recap;
use App\Support\Semester;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use UnitEnum;

/** Rekap absen per mata pelajaran untuk satu semester, bisa diekspor ke CSV (Excel). */
class AttendanceRecap extends Page
{
    protected string $view = 'filament.pages.attendance-recap';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Akademik';

    protected static ?string $navigationLabel = 'Rekap Absensi';

    protected static ?string $title = 'Rekap Absensi per Semester';

    protected static ?int $navigationSort = 7;

    public ?array $filters = [];

    public function mount(): void
    {
        $this->form->fill(['semester' => Semester::current()->key()]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('filters')
            ->columns(3)
            ->components([
                Select::make('semester')->label('Semester')->options(Semester::options())
                    ->required()->selectablePlaceholder(false)->live(),
                Select::make('kelas')->label('Kelas')->options(Student::kelasOptions())
                    ->placeholder('Semua kelas')->live()->afterStateUpdated(fn (callable $set) => $set('course', null)),
                Select::make('course')->label('Mata pelajaran')->placeholder('Semua mapel')->searchable()->live()
                    ->options(fn (callable $get) => $this->courses($get('kelas'))->mapWithKeys(fn (Course $c) => [$c->id => $c->label])),
            ]);
    }

    /** Mapel yang boleh dilihat: admin semua, tutor hanya mapel yang diampu. */
    private function courses(?string $kelas = null, ?int $courseId = null): Collection
    {
        return auth()->user()->manageableCourses()
            ->when($kelas, fn ($q) => $q->where('kelas', $kelas))
            ->when($courseId, fn ($q) => $q->whereKey($courseId))
            ->orderBy('paket')->orderBy('kelas')->orderBy('name')->get();
    }

    public function semester(): Semester
    {
        return Semester::fromKey($this->filters['semester'] ?? null);
    }

    public function recap(): Collection
    {
        $courseId = filled($this->filters['course'] ?? null) ? (int) $this->filters['course'] : null;

        return Recap::build($this->semester(), $this->courses($this->filters['kelas'] ?? null, $courseId));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label('Ekspor CSV (Excel)')->icon(Heroicon::OutlinedArrowDownTray)
                ->action(fn () => $this->export()),
        ];
    }

    public function export()
    {
        $semester = $this->semester();
        $recap = $this->recap();
        $filename = 'rekap-absensi-'.str(str_replace('/', '-', $semester->label()))->slug()
            .(filled($this->filters['kelas'] ?? null) ? '-'.str($this->filters['kelas'])->slug() : '').'.csv';

        return response()->streamDownload(function () use ($recap, $semester) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM supaya Excel baca UTF-8
            fputcsv($out, ['Semester', 'Mapel', 'Paket', 'Kelas', 'Nama', 'NISN', 'Jumlah pertemuan', 'Hadir', 'Izin', 'Sakit', 'Alpa', '% Hadir'], ';');
            foreach ($recap as $r) {
                foreach ($r['students'] as $row) {
                    fputcsv($out, [
                        $semester->label(), $r['course']->name, $r['course']->paket, $r['course']->kelas,
                        $row['student']->user->name, $row['student']->nisn, $row['total'],
                        $row['hadir'], $row['izin'], $row['sakit'], $row['alpa'],
                        $row['percent'] === null ? '-' : $row['percent'].'%',
                    ], ';');
                }
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
