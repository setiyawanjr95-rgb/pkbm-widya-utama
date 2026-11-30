<?php

namespace App\Filament\Resources\Attendances;

use App\Filament\Resources\Attendances\Pages\ManageAttendances;
use App\Models\Attendance;
use App\Models\Schedule;
use App\Models\Student;
use App\Support\Semester;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use UnitEnum;

class AttendanceResource extends Resource
{
    protected static ?string $model = Attendance::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Akademik';

    protected static ?string $modelLabel = 'absensi';

    protected static ?string $pluralModelLabel = 'Absensi';

    protected static ?int $navigationSort = 6;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Select::make('schedule_id')->label('Jadwal')->required()->columnSpanFull()
                    ->relationship('schedule', 'id', fn ($query) => $query->with('course')->latest('date'))
                    ->getOptionLabelFromRecordUsing(fn (Schedule $r) => $r->date->format('d/m/Y').' '.substr($r->start_time, 0, 5)
                        ." · {$r->course->name} ({$r->course->paket} {$r->course->kelas})")
                    ->searchable()->live(),
                Select::make('student_id')->label('Warga belajar')->required()->columnSpanFull()
                    ->options(function (callable $get) {
                        $schedule = Schedule::with('course')->find($get('schedule_id'));
                        $query = $schedule
                            ? Student::inGroup($schedule->course->paket, $schedule->course->kelas)
                            : Student::query()->where('active', true);

                        return $query->with('user')->get()->sortBy('user.name')
                            ->mapWithKeys(fn (Student $st) => [$st->id => "{$st->user->name} ({$st->nisn})"]);
                    })
                    ->searchable(),
                Select::make('status')->label('Status')->options(Attendance::STATUSES)->required()->default('hadir'),
                Textarea::make('note')->label('Keterangan')->rows(2)->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['student.user', 'schedule.course']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('schedule.date')->label('Tanggal')->date('d M Y')->sortable()
                    ->description(fn (Attendance $r) => substr($r->schedule->start_time, 0, 5).' - '.substr($r->schedule->end_time, 0, 5)),
                TextColumn::make('student.user.name')->label('Warga belajar')->searchable()
                    ->description(fn (Attendance $r) => 'NISN '.$r->student->nisn),
                TextColumn::make('schedule.course.name')->label('Mapel')
                    ->description(fn (Attendance $r) => "{$r->schedule->course->paket} · {$r->schedule->course->kelas}"),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (string $state) => Attendance::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => Attendance::COLORS[$state] ?? 'gray'),
                TextColumn::make('face_score')->label('Wajah')->badge()->placeholder('-')
                    ->formatStateUsing(fn ($state) => 'Cocok '.round($state * 100).'%')->color('success'),
                TextColumn::make('note')->label('Keterangan')->limit(40)->placeholder('-'),
                TextColumn::make('checked_in_at')->label('Waktu absen')->dateTime('d M H:i')->placeholder('-')
                    ->description(fn (Attendance $r) => $r->source === 'admin' ? 'oleh admin' : 'dari app'),
            ])
            ->filters([
                SelectFilter::make('status')->options(Attendance::STATUSES),
                SelectFilter::make('course')->label('Mapel')
                    ->relationship('schedule.course', 'name')->searchable()->preload(),
                SelectFilter::make('kelas')->options(Student::kelasOptions())
                    ->query(fn ($query, array $data) => $query->when($data['value'], fn ($q, $v) => $q->whereRelation('student', 'kelas', $v))),
                SelectFilter::make('schedule_id')->label('Jadwal')
                    ->relationship('schedule', 'id')
                    ->getOptionLabelFromRecordUsing(fn (Schedule $r) => $r->date->format('d/m/Y').' · '.$r->course->name),
                SelectFilter::make('semester')->label('Semester')->options(Semester::options())
                    ->query(fn ($query, array $data) => $query->when($data['value'], function ($q, $key) {
                        $sem = Semester::fromKey($key);
                        $q->whereHas('schedule', fn ($s) => $s->whereBetween('date', [$sem->start()->toDateString(), $sem->end()->toDateString()]));
                    })),
                Filter::make('month')->label('Bulan')
                    ->schema([DatePicker::make('month')->label('Bulan (pilih tanggal mana saja)')])
                    ->query(fn ($query, array $data) => $query->when($data['month'], fn ($q, $m) => $q->whereHas('schedule',
                        fn ($s) => $s->whereYear('date', substr($m, 0, 4))->whereMonth('date', substr($m, 5, 2))))),
            ])
            ->recordActions([
                Action::make('selfie')->label('Selfie')->icon(Heroicon::OutlinedCamera)->color('gray')
                    ->visible(fn (Attendance $r) => $r->selfie_path !== null)
                    ->modalHeading(fn (Attendance $r) => 'Selfie absen '.$r->student->user->name)
                    ->modalDescription(fn (Attendance $r) => 'Kemiripan dengan foto acuan: '.round(($r->face_score ?? 0) * 100).'%')
                    ->modalContent(fn (Attendance $r) => new HtmlString('<div style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap">'
                        .'<figure><img src="'.e(route('faces.selfie', $r)).'" style="max-height:320px;border-radius:12px" alt="Selfie"><figcaption style="text-align:center;font-size:12px">Selfie absen</figcaption></figure>'
                        .($r->student->face_photo_path ? '<figure><img src="'.e(route('faces.reference', $r->student)).'" style="max-height:320px;border-radius:12px" alt="Acuan"><figcaption style="text-align:center;font-size:12px">Foto acuan</figcaption></figure>' : '')
                        .'</div>'))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Tutup'),
                Action::make('proof')->label('Bukti')->icon(Heroicon::OutlinedPaperClip)
                    ->visible(fn (Attendance $r) => $r->proof_path !== null)
                    ->action(fn (Attendance $r) => Storage::disk('local')->download($r->proof_path)),
                EditAction::make()->mutateDataUsing(fn (array $data) => [...$data, 'source' => 'admin']),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageAttendances::route('/'),
        ];
    }
}
