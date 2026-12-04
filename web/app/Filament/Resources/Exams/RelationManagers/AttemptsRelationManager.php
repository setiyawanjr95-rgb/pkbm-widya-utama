<?php

namespace App\Filament\Resources\Exams\RelationManagers;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamQuestion;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/** Pengerjaan ujian: lihat jawaban, nilai esai, atau reset supaya warga belajar bisa mengulang. */
class AttemptsRelationManager extends RelationManager
{
    protected static string $relationship = 'attempts';

    protected static ?string $title = 'Pengerjaan';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['student.user', 'exam.questions']))
            ->defaultSort('started_at', 'desc')
            ->columns([
                TextColumn::make('student.user.name')->label('Warga belajar')->searchable()
                    ->description(fn (ExamAttempt $r) => 'NISN '.$r->student->nisn),
                TextColumn::make('started_at')->label('Mulai')->dateTime('d M Y H:i'),
                TextColumn::make('submitted_at')->label('Selesai')->dateTime('d M Y H:i')
                    ->placeholder('Sedang mengerjakan'),
                TextColumn::make('answered')->label('Dijawab')
                    ->state(fn (ExamAttempt $r) => collect($r->answers ?? [])->filter(fn ($v) => $v !== null && $v !== '')->count()
                        .' / '.count($r->layout['questions'] ?? [])),
                TextColumn::make('face_score')->label('Wajah')->placeholder('-')
                    ->formatStateUsing(fn ($state) => number_format($state * 100, 0).'%'),
                TextColumn::make('score')->label('Nilai')->badge()
                    ->state(fn (ExamAttempt $r) => $r->isFinished() ? ($r->score ?? 'Perlu dinilai') : '-')
                    ->color(fn ($state) => match (true) {
                        $state === 'Perlu dinilai' => 'warning',
                        ! is_int($state) => 'gray',
                        $state >= 70 => 'success',
                        default => 'danger',
                    }),
            ])
            ->filters([
                TernaryFilter::make('pending')->label('Esai belum dinilai')
                    ->queries(
                        true: fn ($query) => $query->whereNotNull('submitted_at')->whereNull('score'),
                        false: fn ($query) => $query->whereNotNull('score'),
                    ),
            ])
            ->recordActions([
                Action::make('check')->label('Periksa')->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn (ExamAttempt $r) => $r->isFinished())
                    ->modalHeading(fn (ExamAttempt $r) => 'Jawaban '.$r->student->user->name)
                    ->modalSubmitActionLabel('Simpan nilai esai')
                    ->schema(fn (ExamAttempt $record) => self::answerSheet($record))
                    ->action(function (ExamAttempt $record, array $data) {
                        $points = collect($data)
                            ->filter(fn ($v, $k) => str_starts_with($k, 'essay_') && $v !== null && $v !== '')
                            ->mapWithKeys(fn ($v, $k) => [(int) substr($k, 6) => (int) $v])->all();
                        if ($points) {
                            $record->gradeEssays($points);
                        }
                    }),
                Action::make('reset')->label('Reset')->icon(Heroicon::OutlinedArrowPath)->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('Pengerjaan ini dihapus, jadi warga belajar bisa mengerjakan ulang (selama ujian masih dibuka). Nilainya juga ikut dihapus.')
                    ->action(function (ExamAttempt $record) {
                        $exam = $record->exam;
                        $studentId = $record->student_id;
                        $record->delete();
                        ExamAttempt::syncGradeFor($exam, $studentId);
                    }),
            ]);
    }

    /** Lembar jawaban: tiap soal + jawaban + poin; soal esai diberi isian poin. */
    private static function answerSheet(ExamAttempt $attempt): array
    {
        $answers = $attempt->answers ?? [];
        $points = $attempt->pointsPerQuestion();
        $essay = $attempt->essay_points ?? [];
        /** @var Exam $exam */
        $exam = $attempt->exam;
        $byId = $exam->questions->keyBy('id');

        return collect($attempt->layout['questions'] ?? [])->filter(fn ($id) => $byId->has($id))->values()
            ->map(function ($id, $i) use ($byId, $answers, $points, $essay) {
                /** @var ExamQuestion $q */
                $q = $byId[$id];
                $given = $answers[$id] ?? null;
                $fields = [
                    TextEntry::make("q_{$id}")->hiddenLabel()->state($q->question),
                    TextEntry::make("a_{$id}")->label('Jawaban')->state($q->givenLabel($given)),
                ];
                if ($q->isEssay()) {
                    $fields[] = TextInput::make("essay_{$id}")->label("Poin (maks {$q->points})")
                        ->numeric()->minValue(0)->maxValue($q->points)->default($essay[$id] ?? null);
                } else {
                    $fields[] = TextEntry::make("k_{$id}")->label('Kunci')->state($q->answerLabel());
                    $fields[] = TextEntry::make("p_{$id}")->label('Poin')->state("{$points[$id]} / {$q->points}")
                        ->badge()->color($points[$id] ? 'success' : 'danger');
                }

                return Section::make('Soal '.($i + 1).' · '.ExamQuestion::TYPES[$q->type])->schema($fields)->compact();
            })->all();
    }
}
