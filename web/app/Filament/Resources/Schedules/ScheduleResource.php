<?php

namespace App\Filament\Resources\Schedules;

use App\Filament\Resources\Schedules\Pages\ManageSchedules;
use App\Models\Attendance;
use App\Models\Course;
use App\Models\Schedule;
use App\Models\Student;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class ScheduleResource extends Resource
{
    protected static ?string $model = Schedule::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Akademik';

    protected static ?string $modelLabel = 'jadwal';

    protected static ?string $pluralModelLabel = 'Jadwal';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Select::make('course_id')->label('Mata pelajaran')->required()->columnSpanFull()
                    ->relationship('course', 'name')
                    ->getOptionLabelFromRecordUsing(fn (Course $record) => $record->label)
                    ->searchable()->preload(),
                DatePicker::make('date')->label('Tanggal')->required()->default(today()),
                TextInput::make('repeat_weeks')->label('Ulangi tiap minggu (berapa kali)')
                    ->numeric()->minValue(1)->maxValue(26)->default(1)
                    ->helperText('Isi 12 untuk bikin jadwal mingguan selama 12 minggu.')
                    ->visibleOn('create'),
                TimePicker::make('start_time')->label('Mulai (format 24 jam)')->required()->seconds(false)
                    ->native(false)->displayFormat('H:i')->placeholder('07:30'),
                TimePicker::make('end_time')->label('Selesai (format 24 jam)')->required()->seconds(false)
                    ->native(false)->displayFormat('H:i')->placeholder('09:00')->after('start_time'),
                TextInput::make('tutor')->label('Tutor')->placeholder('Kosongkan = tutor mapel'),
                TextInput::make('room')->label('Ruang / tempat'),
                TextInput::make('meeting_url')->label('Link kelas online')->url()->columnSpanFull()
                    ->placeholder('https://meet.google.com/...')
                    ->helperText('Opsional. Tombol "Gabung kelas" muncul di app kalau diisi.'),
                Toggle::make('track_attendance')->label('Wajib absen')->default(true)->columnSpanFull()
                    ->helperText('Kalau aktif, warga belajar yang tidak absen sampai jadwal selesai dihitung alpa.'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('course'))
            ->defaultSort('date')
            ->columns([
                TextColumn::make('date')->label('Tanggal')->date('l, d M Y')->sortable(),
                TextColumn::make('start_time')->label('Jam')
                    ->formatStateUsing(fn (Schedule $r) => substr($r->start_time, 0, 5).' - '.substr($r->end_time, 0, 5)),
                TextColumn::make('course.name')->label('Mapel')->searchable()
                    ->description(fn (Schedule $r) => "{$r->course->paket} · {$r->course->kelas}"),
                TextColumn::make('tutor')->label('Tutor')->placeholder('-'),
                TextColumn::make('room')->label('Ruang')->placeholder('-')
                    ->description(fn (Schedule $r) => $r->meeting_url ? 'Online' : null),
                TextColumn::make('attendances_count')->label('Absen')->counts('attendances')->badge()->color('gray')
                    ->formatStateUsing(fn (Schedule $r, $state) => $r->track_attendance ? $state : 'tidak wajib'),
            ])
            ->filters([
                SelectFilter::make('course')->label('Mapel')->relationship('course', 'name')->searchable()->preload(),
                Filter::make('upcoming')->label('Mulai hari ini')->default()
                    ->query(fn ($query) => $query->whereDate('date', '>=', today())),
            ])
            ->recordActions([
                Action::make('attendance')->label('Absensi')->visible(fn (Schedule $r) => $r->track_attendance)->icon(Heroicon::OutlinedClipboardDocumentCheck)
                    ->modalHeading(fn (Schedule $r) => 'Absensi '.$r->course->name.' · '.$r->date->translatedFormat('d M Y'))
                    ->modalDescription('Centang warga belajar yang hadir. Izin/sakit diisi lewat menu Absensi.')
                    ->fillForm(fn (Schedule $r) => ['hadir' => $r->attendances()->where('status', 'hadir')->pluck('student_id')->all()])
                    ->schema(fn (Schedule $r) => [
                        CheckboxList::make('hadir')->label('Hadir')->columns(2)->bulkToggleable()
                            ->options(Student::inGroup($r->course->paket, $r->course->kelas)->with('user')->get()
                                ->sortBy('user.name')->mapWithKeys(fn (Student $st) => [$st->id => $st->user->name])),
                    ])
                    ->action(function (Schedule $r, array $data) {
                        $hadir = array_map('intval', $data['hadir'] ?? []);
                        $r->attendances()->where('status', 'hadir')->whereNotIn('student_id', $hadir)->delete();
                        foreach ($hadir as $id) {
                            $att = Attendance::firstOrNew(['schedule_id' => $r->id, 'student_id' => $id]);
                            if ($att->exists && $att->status === 'hadir') {
                                continue;
                            }
                            $att->fill(['status' => 'hadir', 'source' => 'admin', 'checked_in_at' => $att->checked_in_at ?? now()])->save();
                        }
                        Notification::make()->title('Absensi disimpan')->success()->send();
                    }),
                EditAction::make(),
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
            'index' => ManageSchedules::route('/'),
        ];
    }
}
