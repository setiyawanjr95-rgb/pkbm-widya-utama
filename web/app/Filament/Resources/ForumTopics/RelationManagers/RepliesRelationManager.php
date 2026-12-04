<?php

namespace App\Filament\Resources\ForumTopics\RelationManagers;

use App\Models\ForumReply;
use Filament\Actions\DeleteAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class RepliesRelationManager extends RelationManager
{
    protected static string $relationship = 'replies';

    protected static ?string $title = 'Balasan';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('user'))
            ->defaultSort('id')
            ->columns([
                TextColumn::make('user.name')->label('Penulis')
                    ->description(fn (ForumReply $r) => $r->created_at->format('d M Y H:i')),
                TextColumn::make('body')->label('Balasan')->wrap(),
                ImageColumn::make('photo_path')->label('Foto')->disk('public'),
                IconColumn::make('is_answer')->label('Jawaban tutor')->boolean(),
            ])
            ->recordActions([DeleteAction::make()]);
    }
}
