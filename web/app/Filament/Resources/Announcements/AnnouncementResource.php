<?php

namespace App\Filament\Resources\Announcements;

use App\Filament\Resources\Announcements\Pages\ManageAnnouncements;
use App\Models\Announcement;
use App\Models\Student;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class AnnouncementResource extends Resource
{
    protected static ?string $model = Announcement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|UnitEnum|null $navigationGroup = 'Akademik';

    protected static ?string $modelLabel = 'pengumuman';

    protected static ?string $pluralModelLabel = 'Pengumuman';

    protected static ?int $navigationSort = 6;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('title')->label('Judul')->required()->maxLength(255)->columnSpanFull(),
                Textarea::make('body')->label('Isi pengumuman')->required()->rows(5)->columnSpanFull(),
                Select::make('paket')->label('Untuk')->options(Student::PAKET)->placeholder('Semua paket')->live()
                    ->afterStateUpdated(fn (Set $set) => $set('kelas', null)),
                Select::make('kelas')->label('Kelas')->placeholder('Semua kelas')
                    ->options(fn (Get $get) => Student::kelasOptions($get('paket')))
                    ->visible(fn (Get $get) => filled($get('paket'))),
                DateTimePicker::make('published_at')->label('Tayang mulai')->default(now())->seconds(false)
                    ->native(false)->displayFormat('d/m/Y H:i')
                    ->helperText('Kosongkan untuk simpan sebagai draf. Notifikasi dikirim saat dibuat.'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('published_at', 'desc')
            ->columns([
                TextColumn::make('title')->label('Judul')->searchable()->wrap()
                    ->description(fn (Announcement $r) => str($r->body)->limit(80)),
                TextColumn::make('paket')->label('Untuk')->badge()->placeholder('Semua')
                    ->formatStateUsing(fn (Announcement $r) => trim("{$r->paket} {$r->kelas}")),
                TextColumn::make('author.name')->label('Dibuat oleh')->placeholder('-')->toggleable(),
                TextColumn::make('published_at')->label('Tayang')->dateTime('d M Y H:i')->sortable()->placeholder('Draf'),
            ])
            ->recordActions([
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
            'index' => ManageAnnouncements::route('/'),
        ];
    }
}
