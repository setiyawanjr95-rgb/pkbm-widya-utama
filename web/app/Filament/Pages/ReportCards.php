<?php

namespace App\Filament\Pages;

use App\Models\Course;
use App\Models\ReportNote;
use App\Models\Student;
use App\Support\ReportCard;
use App\Support\ReportCardExport;
use App\Support\Semester;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use UnitEnum;

/** Nilai akhir rapor satu kelas per semester: tabel, ekspor Excel, cetak rapor, catatan per warga belajar. */
class ReportCards extends Page
{
    protected string $view = 'filament.pages.report-cards';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static string|UnitEnum|null $navigationGroup = 'Akademik';

    protected static ?string $navigationLabel = 'Rapor';

    protected static ?string $title = 'Rapor per Semester';

    protected static ?int $navigationSort = 8;

    public ?array $filters = [];

    public function mount(): void
    {
        $this->form->fill([
            'semester' => Semester::current()->key(),
            'kelas' => auth()->user()->manageableCourses()->orderBy('paket')->orderBy('kelas')->value('kelas'),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('filters')
            ->columns(2)
            ->components([
                Select::make('semester')->label('Semester')->options(Semester::options())
                    ->required()->selectablePlaceholder(false)->live(),
                Select::make('kelas')->label('Kelas')->options(Student::kelasOptions())
                    ->required()->selectablePlaceholder(false)->live(),
            ]);
    }

    public function semester(): Semester
    {
        return Semester::fromKey($this->filters['semester'] ?? null);
    }

    public function kelas(): ?string
    {
        return $this->filters['kelas'] ?? null;
    }

    /** Mapel kelas ini yang boleh dilihat: admin semua, tutor hanya mapel yang diampu. */
    public function courses(): Collection
    {
        return auth()->user()->manageableCourses()->where('kelas', $this->kelas())->orderBy('name')->get();
    }

    /**
     * Baris per warga belajar: nilai per mapel (id mapel => hasil) + rata-rata.
     *
     * @return Collection<int, array{student: Student, scores: array, average: ?float}>
     */
    public function rows(): Collection
    {
        $courses = $this->courses();
        $students = self::roster($this->semester(), $this->kelas());
        $byCourse = ReportCard::build($this->semester(), $courses, roster: $students)
            ->mapWithKeys(fn (array $r) => [$r['course']->id => $r['students']->keyBy(fn ($row) => $row['student']->id)]);
        $notes = ReportNote::where('semester', $this->semester()->key())->whereIn('student_id', $students->pluck('id'))
            ->pluck('note', 'student_id');

        return $students->values()->map(function (Student $st) use ($courses, $byCourse, $notes) {
            $scores = $courses->mapWithKeys(fn (Course $c) => [$c->id => $byCourse[$c->id][$st->id] ?? null])->all();
            $finals = collect($scores)->pluck('final')->filter(fn ($v) => $v !== null);

            return [
                'student' => $st,
                'scores' => $scores,
                'average' => $finals->isEmpty() ? null : round($finals->avg(), 1),
                'note' => $notes[$st->id] ?? null,
            ];
        });
    }

    /** Warga belajar yang tercatat di kelas ini pada tahun ajaran semester tersebut (termasuk yang sudah lulus/naik). */
    public static function roster(Semester $semester, ?string $kelas): Collection
    {
        return Student::inClassOf($semester->year, (string) $kelas)->with('user:id,name')->get()->sortBy('user.name')->values();
    }

    public static function paketOf(?string $kelas): ?string
    {
        foreach (Student::KELAS as $paket => $list) {
            if (in_array($kelas, $list, true)) {
                return $paket;
            }
        }

        return null;
    }

    public function printUrl(?Student $student = null): string
    {
        return route('report-cards.print', array_filter([
            'semester' => $this->semester()->key(),
            'kelas' => $this->kelas(),
            'student' => $student?->id,
        ]));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')->label('Cetak rapor sekelas')->icon(Heroicon::OutlinedPrinter)
                ->url(fn () => $this->printUrl(), shouldOpenInNewTab: true),
            Action::make('export')->label('Ekspor Excel')->icon(Heroicon::OutlinedArrowDownTray)
                ->action(fn () => $this->export()),
        ];
    }

    public function export()
    {
        $semester = $this->semester();
        $path = ReportCardExport::xlsx($semester, $this->courses(), $this->rows());
        $name = 'nilai-rapor-'.str(str_replace('/', '-', $semester->label()))->slug().'-'.str($this->kelas())->slug().'.xlsx';

        return response()->download($path, $name)->deleteFileAfterSend();
    }

    /** Catatan tutor/wali untuk satu warga belajar (dicetak di rapor). */
    public function noteAction(): Action
    {
        return Action::make('note')->label('Catatan')->icon(Heroicon::OutlinedChatBubbleBottomCenterText)
            ->link()->size('sm')
            ->modalHeading(fn (array $arguments) => 'Catatan rapor '.Student::with('user')->find($arguments['student'])?->user->name)
            ->fillForm(fn (array $arguments) => ['note' => ReportNote::where('student_id', $arguments['student'])
                ->where('semester', $this->semester()->key())->value('note')])
            ->schema([
                Textarea::make('note')->label('Catatan untuk warga belajar')->rows(4)->maxLength(1000)
                    ->placeholder('Contoh: Rajin mengikuti kegiatan belajar. Tingkatkan lagi latihan soal Matematika.'),
            ])
            ->action(function (array $data, array $arguments) {
                $key = ['student_id' => $arguments['student'], 'semester' => $this->semester()->key()];
                if (blank($data['note'])) {
                    ReportNote::where($key)->delete();
                } else {
                    ReportNote::updateOrCreate($key, ['note' => trim($data['note'])]);
                }
                Notification::make()->title('Catatan disimpan')->success()->send();
            });
    }
}
