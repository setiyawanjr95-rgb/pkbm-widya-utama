<?php

namespace App\Filament\Resources\Exams;

use App\Filament\Resources\Exams\Pages\CreateExam;
use App\Filament\Resources\Exams\Pages\EditExam;
use App\Filament\Resources\Exams\Pages\ListExams;
use App\Filament\Resources\Exams\RelationManagers\AttemptsRelationManager;
use App\Models\Course;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamQuestion;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Ujian berwaktu (CBT): pengaturan, soal, dan pengerjaan warga belajar. */
class ExamResource extends Resource
{
    protected static ?string $model = Exam::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Akademik';

    protected static ?string $modelLabel = 'ujian';

    protected static ?string $pluralModelLabel = 'Ujian (CBT)';

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Pengaturan ujian')
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    Select::make('course_id')->label('Mata pelajaran')->required()
                        ->relationship('course', 'name')
                        ->getOptionLabelFromRecordUsing(fn (Course $record) => $record->label)
                        ->searchable()->preload(),
                    TextInput::make('title')->label('Judul ujian')->required()->maxLength(255)
                        ->placeholder('Contoh: Ujian Tengah Semester'),
                    DateTimePicker::make('opens_at')->label('Dibuka')->required()->seconds(false)
                        ->native(false)->displayFormat('d/m/Y H:i')
                        ->default(now()->addDay()->setTime(8, 0)),
                    DateTimePicker::make('closes_at')->label('Ditutup')->required()->seconds(false)
                        ->native(false)->displayFormat('d/m/Y H:i')->after('opens_at')
                        ->default(now()->addDay()->setTime(16, 0)),
                    TextInput::make('duration_minutes')->label('Durasi mengerjakan (menit)')->required()
                        ->numeric()->minValue(1)->maxValue(600)->default(60)
                        ->helperText('Dihitung sejak warga belajar menekan Mulai. Waktu habis = jawaban dikumpulkan otomatis.'),
                    TextInput::make('max_attempts')->label('Jatah mengerjakan')->required()
                        ->numeric()->minValue(1)->maxValue(10)->default(1)
                        ->helperText('Kalau lebih dari 1, nilai yang dipakai adalah yang tertinggi.'),
                    Textarea::make('description')->label('Petunjuk ujian')->rows(3)->columnSpanFull(),
                    Toggle::make('shuffle_questions')->label('Acak urutan soal')->default(true),
                    Toggle::make('shuffle_options')->label('Acak urutan pilihan jawaban')->default(true),
                    Toggle::make('show_score')->label('Tampilkan nilai setelah selesai')->default(true),
                    Toggle::make('review_after_close')->label('Buka pembahasan setelah ujian ditutup')
                        ->helperText('Warga belajar bisa melihat jawaban benar setelah waktu tutup.'),
                    Toggle::make('require_face')->label('Wajib verifikasi wajah saat mulai')
                        ->helperText('Selfie dicocokkan dengan data wajah yang sudah disetujui.'),
                    Toggle::make('require_materials')->label('Wajib selesaikan semua materi dulu')
                        ->helperText('Ujian baru bisa dimulai setelah semua materi mapel ini selesai.'),
                    Toggle::make('published')->label('Terbitkan')
                        ->helperText('Ujian baru tampil di app setelah diterbitkan. Warga belajar dapat notifikasi.'),
                ]),
            Section::make('Soal')
                ->columnSpanFull()
                ->description('Pilihan ganda, benar/salah, dan isian dinilai otomatis. Esai dinilai tutor di tab Pengerjaan.')
                ->schema([
                    Repeater::make('questions')->hiddenLabel()
                        ->relationship()
                        ->orderColumn('sort')
                        ->addActionLabel('Tambah soal')
                        ->itemLabel(fn (array $state) => (ExamQuestion::TYPES[$state['type'] ?? ''] ?? 'Soal').': '
                            .str($state['question'] ?? 'Soal baru')->limit(60))
                        ->collapsible()
                        ->cloneable()
                        ->columns(3)
                        // Kunci jawaban disimpan di satu kolom JSON, tapi di form dipisah per jenis soal.
                        ->mutateRelationshipDataBeforeFillUsing(fn (array $data) => [
                            ...$data,
                            'answer_pg' => $data['type'] === 'pg' ? (string) $data['answer'] : null,
                            'answer_bs' => $data['type'] === 'bs' ? ($data['answer'] ? '1' : '0') : null,
                            'answer_isian' => $data['type'] === 'isian' ? (array) $data['answer'] : [],
                        ])
                        ->mutateRelationshipDataBeforeCreateUsing(fn (array $data) => self::packAnswer($data))
                        ->mutateRelationshipDataBeforeSaveUsing(fn (array $data) => self::packAnswer($data))
                        ->schema([
                            Select::make('type')->label('Jenis soal')->options(ExamQuestion::TYPES)
                                ->required()->default('pg')->live(),
                            TextInput::make('points')->label('Poin')->numeric()->minValue(1)->maxValue(100)
                                ->default(1)->required(),
                            Select::make('answer_pg')->label('Jawaban benar')
                                ->options(['A', 'B', 'C', 'D', 'E'])
                                ->required(fn (Get $get) => $get('type') === 'pg')
                                ->visible(fn (Get $get) => $get('type') === 'pg'),
                            Select::make('answer_bs')->label('Jawaban benar')
                                ->options(['1' => 'Benar', '0' => 'Salah'])
                                ->required(fn (Get $get) => $get('type') === 'bs')
                                ->visible(fn (Get $get) => $get('type') === 'bs'),
                            Textarea::make('question')->label('Pertanyaan')->required()->rows(3)->columnSpanFull(),
                            Repeater::make('options')->label('Pilihan jawaban (urut A, B, C, ...)')
                                ->simple(TextInput::make('text')->required())
                                ->minItems(2)->maxItems(5)->defaultItems(4)->reorderable(false)
                                ->addActionLabel('Tambah pilihan')
                                ->visible(fn (Get $get) => $get('type') === 'pg')
                                ->columnSpanFull(),
                            TagsInput::make('answer_isian')->label('Jawaban yang diterima')
                                ->placeholder('Ketik jawaban lalu Enter')
                                ->helperText('Boleh lebih dari satu. Huruf besar/kecil dan spasi berlebih diabaikan.')
                                ->required(fn (Get $get) => $get('type') === 'isian')
                                ->visible(fn (Get $get) => $get('type') === 'isian')
                                ->columnSpanFull(),
                        ]),
                ]),
        ]);
    }

    /** Gabungkan kunci jawaban form ke kolom answer sesuai jenis soal. */
    public static function packAnswer(array $data): array
    {
        $type = $data['type'];
        $data['answer'] = match ($type) {
            'pg' => (int) ($data['answer_pg'] ?? 0),
            'bs' => ($data['answer_bs'] ?? '1') === '1',
            'isian' => array_values(array_filter(array_map('trim', $data['answer_isian'] ?? []), 'strlen')),
            default => null,
        };
        if ($type !== 'pg') {
            $data['options'] = null;
        }
        unset($data['answer_pg'], $data['answer_bs'], $data['answer_isian']);

        return $data;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('course')->withCount([
                'questions',
                'attempts as finished_count' => fn ($q) => $q->whereNotNull('submitted_at'),
                'attempts as pending_count' => fn ($q) => $q->whereNotNull('submitted_at')->whereNull('score'),
            ]))
            ->defaultSort('opens_at', 'desc')
            ->columns([
                TextColumn::make('title')->label('Ujian')->searchable()->wrap()
                    ->description(fn (Exam $r) => $r->questions_count.' soal · '.$r->duration_minutes.' menit'),
                TextColumn::make('course.name')->label('Mapel')
                    ->description(fn (Exam $r) => "{$r->course->paket} · {$r->course->kelas}"),
                TextColumn::make('opens_at')->label('Dibuka')->dateTime('d M Y H:i')->sortable()
                    ->description(fn (Exam $r) => 's/d '.$r->closes_at->translatedFormat('d M Y H:i')),
                IconColumn::make('published')->label('Terbit')->boolean(),
                TextColumn::make('finished_count')->label('Selesai')
                    ->formatStateUsing(fn (Exam $r) => $r->finished_count.' / '.$r->course->students()->count()),
                TextColumn::make('pending_count')->label('Esai belum dinilai')->badge()
                    ->color(fn (int $state) => $state ? 'warning' : 'success'),
            ])
            ->filters([
                SelectFilter::make('course')->label('Mapel')->relationship('course', 'name')->searchable()->preload(),
            ])
            ->recordActions([
                EditAction::make()->label('Buka'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            AttemptsRelationManager::class,
        ];
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = ExamAttempt::whereNotNull('submitted_at')->whereNull('score')->count();

        return $pending ?: null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Esai menunggu dinilai';
    }

    public static function getPages(): array
    {
        return [
            'index' => ListExams::route('/'),
            'create' => CreateExam::route('/create'),
            'edit' => EditExam::route('/{record}/edit'),
        ];
    }
}
