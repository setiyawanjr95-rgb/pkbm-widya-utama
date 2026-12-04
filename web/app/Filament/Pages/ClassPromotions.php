<?php

namespace App\Filament\Pages;

use App\Models\Student;
use App\Models\StudentClassHistory;
use App\Support\ClassPromotion;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use UnitEnum;

/** Kenaikan kelas massal di akhir tahun ajaran (khusus admin). */
class ClassPromotions extends Page
{
    protected string $view = 'filament.pages.class-promotions';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowTrendingUp;

    protected static string|UnitEnum|null $navigationGroup = 'Akademik';

    protected static ?string $navigationLabel = 'Kenaikan Kelas';

    protected static ?string $title = 'Kenaikan Kelas';

    protected static ?int $navigationSort = 9;

    public ?array $filters = [];

    /** id warga belajar => naik|tinggal|lulus */
    public array $decisions = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->role === 'admin';
    }

    public function mount(): void
    {
        $this->form->fill(['year' => ClassPromotion::defaultFromYear(), 'kelas' => 'Kelas 1']);
        $this->resetDecisions();
    }

    public function form(Schema $schema): Schema
    {
        $years = collect(range(ClassPromotion::defaultFromYear() + 1, ClassPromotion::defaultFromYear() - 2))
            ->mapWithKeys(fn ($y) => [$y => $y.'/'.($y + 1)]);

        return $schema
            ->statePath('filters')
            ->columns(2)
            ->components([
                Select::make('year')->label('Tahun ajaran yang berakhir')->options($years)
                    ->required()->selectablePlaceholder(false)->live()->afterStateUpdated(fn () => $this->resetDecisions()),
                Select::make('kelas')->label('Kelas')->options(Student::kelasOptions())
                    ->required()->selectablePlaceholder(false)->live()->afterStateUpdated(fn () => $this->resetDecisions()),
            ]);
    }

    public function year(): int
    {
        return (int) ($this->filters['year'] ?? ClassPromotion::defaultFromYear());
    }

    /** Warga belajar aktif di kelas & tahun ini yang belum diproses. */
    public function pending(): Collection
    {
        return Student::where('active', true)->inClassOf($this->year(), $this->filters['kelas'] ?? '')
            ->whereDoesntHave('classHistories', fn ($q) => $q->where('academic_year', $this->year())->whereNotNull('result'))
            ->with('user:id,name')->get()->sortBy('user.name')->values();
    }

    /** Yang sudah diproses untuk kelas & tahun ini. */
    public function processed(): Collection
    {
        return StudentClassHistory::where('academic_year', $this->year())->where('kelas', $this->filters['kelas'] ?? '')
            ->whereNotNull('result')->with('student.user:id,name')->get()->sortBy('student.user.name')->values();
    }

    public function resetDecisions(): void
    {
        $this->decisions = $this->pending()->mapWithKeys(fn (Student $s) => [$s->id => ClassPromotion::defaultResult($s)])->all();
    }

    public function nextLabel(Student $s): string
    {
        return Student::nextKelas($s->paket, $s->kelas) ?? 'Lulus';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('process')->label('Proses kenaikan kelas')->icon(Heroicon::OutlinedCheckCircle)
                ->requiresConfirmation()
                ->modalDescription(fn () => 'Proses '.count($this->decisions).' warga belajar '.($this->filters['kelas'] ?? '').
                    '? Yang naik pindah kelas, yang lulus akunnya dinonaktifkan. Nilai & rapor tahun lalu tetap tersimpan.')
                ->disabled(fn () => empty($this->decisions))
                ->action(function () {
                    $count = ClassPromotion::run($this->year(), $this->decisions);
                    Notification::make()->success()->title('Kenaikan kelas diproses')
                        ->body("Naik {$count['naik']}, tinggal kelas {$count['tinggal']}, lulus {$count['lulus']}.")->send();
                    $this->resetDecisions();
                }),
        ];
    }
}
