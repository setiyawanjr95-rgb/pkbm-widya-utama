<?php

namespace App\Filament\Pages;

use App\Models\Course;
use App\Support\LearningProgress;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use UnitEnum;

/** Progres materi per warga belajar di satu mapel: siapa yang sudah/belum menyelesaikan materi apa. */
class LearningProgressPage extends Page
{
    protected string $view = 'filament.pages.learning-progress';

    protected static ?string $slug = 'progres-belajar';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static string|UnitEnum|null $navigationGroup = 'Akademik';

    protected static ?string $navigationLabel = 'Progres Belajar';

    protected static ?string $title = 'Progres Belajar per Mapel';

    protected static ?int $navigationSort = 6;

    public ?array $filters = [];

    public function mount(): void
    {
        $this->form->fill(['course' => $this->courses()->first()?->id]);
    }

    /** Admin semua mapel, tutor hanya mapel yang diampu. */
    private function courses(): Collection
    {
        return auth()->user()->manageableCourses()->orderBy('paket')->orderBy('kelas')->orderBy('name')->get();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('filters')
            ->components([
                Select::make('course')->label('Mata pelajaran')->searchable()->live()->selectablePlaceholder(false)
                    ->options(fn () => $this->courses()->mapWithKeys(fn (Course $c) => [$c->id => $c->label])),
            ]);
    }

    public function course(): ?Course
    {
        $id = $this->filters['course'] ?? null;

        return $id ? auth()->user()->manageableCourses()->find($id) : null;
    }

    public function materials(): Collection
    {
        return $this->course()?->materials()->get(['id', 'course_id', 'title', 'type', 'sort', 'min_score']) ?? collect();
    }

    public function rows(): Collection
    {
        return ($course = $this->course()) ? LearningProgress::forCourse($course) : collect();
    }
}
