<?php

namespace App\Filament\Resources\ForumTopics;

use App\Filament\Resources\ForumTopics\Pages\ListForumTopics;
use App\Filament\Resources\ForumTopics\Pages\ViewForumTopic;
use App\Filament\Resources\ForumTopics\RelationManagers\RepliesRelationManager;
use App\Models\ForumTopic;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Pantau forum diskusi app: sematkan, kunci, hapus topik/balasan yang tidak pantas. */
class ForumTopicResource extends Resource
{
    protected static ?string $model = ForumTopic::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static string|UnitEnum|null $navigationGroup = 'Akademik';

    protected static ?string $navigationLabel = 'Diskusi';

    protected static ?string $modelLabel = 'topik diskusi';

    protected static ?string $pluralModelLabel = 'Diskusi';

    protected static ?int $navigationSort = 7;

    /** Tutor hanya melihat diskusi mapel yang diampu. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereIn('course_id', auth()->user()->manageableCourses()->select('id'));
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(3)->schema([
                TextEntry::make('course.name')->label('Mapel'),
                TextEntry::make('user.name')->label('Ditulis oleh'),
                TextEntry::make('created_at')->label('Waktu')->dateTime('d M Y H:i'),
                TextEntry::make('title')->label('Judul')->weight('bold')->columnSpanFull(),
                TextEntry::make('body')->label('Isi')->columnSpanFull(),
                ImageEntry::make('photo_path')->label('Foto')->disk('public')->visible(fn (ForumTopic $r) => $r->photo_path)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['course', 'user'])->withCount('replies'))
            ->defaultSort('last_activity_at', 'desc')
            ->columns([
                TextColumn::make('title')->label('Topik')->searchable()->wrap()
                    ->description(fn (ForumTopic $r) => "{$r->course->name} · {$r->course->kelas}"),
                TextColumn::make('user.name')->label('Penulis')
                    ->description(fn (ForumTopic $r) => $r->user->isStaff() ? 'Tutor/admin' : 'Warga belajar'),
                TextColumn::make('replies_count')->label('Balasan')->alignCenter(),
                TextColumn::make('last_activity_at')->label('Aktivitas terakhir')->since()->sortable(),
                ToggleColumn::make('pinned')->label('Sematkan'),
                ToggleColumn::make('locked')->label('Kunci'),
            ])
            ->filters([
                SelectFilter::make('course')->label('Mapel')
                    ->relationship('course', 'name', fn ($query) => $query->whereIn('id', auth()->user()->manageableCourses()->select('id')))
                    ->searchable()->preload(),
            ])
            ->recordActions([ViewAction::make(), DeleteAction::make()]);
    }

    public static function getRelations(): array
    {
        return [RepliesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListForumTopics::route('/'),
            'view' => ViewForumTopic::route('/{record}'),
        ];
    }
}
