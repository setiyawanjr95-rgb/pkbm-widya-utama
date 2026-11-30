<?php

namespace App\Filament\Resources\Students\Tables;

use App\Models\Student;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\HtmlString;

class StudentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('user'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('user.name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('nisn')->label('NISN')->searchable()->copyable(),
                TextColumn::make('user.username')->label('Username')->searchable()->toggleable(),
                TextColumn::make('paket')->badge()->sortable(),
                TextColumn::make('kelas')->sortable(),
                TextColumn::make('phone')->label('No. HP')->toggleable(),
                IconColumn::make('active')->label('Aktif')->boolean(),
                TextColumn::make('face_status')->label('Wajah')->badge()
                    ->getStateUsing(fn (Student $r) => $r->face_status ?? 'none')
                    ->formatStateUsing(fn (string $state) => Student::FACE_STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => Student::FACE_COLORS[$state] ?? 'gray'),
                TextColumn::make('created_at')->label('Terdaftar')->date('d M Y')->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('paket')->options(Student::PAKET),
                SelectFilter::make('kelas')->options(Student::kelasOptions()),
                TernaryFilter::make('active')->label('Aktif'),
                SelectFilter::make('face_status')->label('Wajah')->options(Student::FACE_STATUSES)
                    ->query(fn ($query, array $data) => $query->when($data['value'], fn ($q, $v) => $v === 'none'
                        ? $q->whereNull('face_status') : $q->where('face_status', $v))),
            ])
            ->recordActions([
                Action::make('face')->label('Wajah')->icon(Heroicon::OutlinedFaceSmile)
                    ->color(fn (Student $r) => $r->face_status === 'pending' ? 'warning' : 'gray')
                    ->visible(fn (Student $r) => $r->face_photo_path !== null)
                    ->modalHeading(fn (Student $r) => 'Foto wajah '.$r->user->name)
                    ->modalDescription(fn (Student $r) => 'Status: '.Student::FACE_STATUSES[$r->face_status ?? 'none']
                        .($r->face_consent_at ? ' · setuju '.$r->face_consent_at->format('d/m/Y H:i') : '')
                        .'. Setujui kalau foto ini benar wajah warga belajar tersebut, jelas, dan sendirian.')
                    ->modalContent(fn (Student $r) => new HtmlString('<img src="'.e(route('faces.reference', $r).'?t='.$r->updated_at?->timestamp)
                        .'" style="max-height:420px;margin:auto;border-radius:12px" alt="Foto wajah">'))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup')
                    ->extraModalFooterActions(fn (Student $r) => [
                        Action::make('approveFace')->label('Setujui')->color('success')->icon(Heroicon::OutlinedCheck)
                            ->visible($r->face_status !== 'approved')
                            ->cancelParentActions()
                            ->action(function () use ($r) {
                                $r->update(['face_status' => 'approved', 'face_reviewed_at' => now(), 'face_note' => null]);
                                Notification::make()->title('Wajah disetujui')->success()->send();
                            }),
                        Action::make('rejectFace')->label($r->face_status === 'approved' ? 'Hapus & minta daftar ulang' : 'Tolak')
                            ->color('danger')->icon(Heroicon::OutlinedXMark)
                            ->schema([TextInput::make('note')->label('Alasan (tampil di app)')->default('Foto kurang jelas, ambil ulang di tempat terang.')->required()])
                            ->cancelParentActions()
                            ->action(function (array $data) use ($r) {
                                $r->clearFace('rejected', $data['note']);
                                Notification::make()->title('Data wajah dihapus, warga belajar diminta daftar ulang')->success()->send();
                            }),
                    ]),
                EditAction::make(),
                Action::make('resetPassword')
                    ->label('Reset password')
                    ->icon(Heroicon::OutlinedKey)
                    ->color('warning')
                    ->schema([TextInput::make('password')->label('Password baru')->password()->revealable()->required()->minLength(6)])
                    ->action(function (Student $record, array $data) {
                        $record->user->update(['password' => $data['password']]);
                        $record->user->tokens()->delete();
                        Notification::make()->title('Password berhasil direset')->success()->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->after(fn (Collection $records) => $records->each(fn ($r) => $r->user()->delete())),
                ]),
            ]);
    }
}
