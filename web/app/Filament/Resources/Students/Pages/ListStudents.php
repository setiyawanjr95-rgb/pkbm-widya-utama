<?php

namespace App\Filament\Resources\Students\Pages;

use App\Filament\Resources\Students\StudentResource;
use App\Support\StudentImport;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Text;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;

class ListStudents extends ListRecords
{
    protected static string $resource = StudentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                Action::make('import')->label('Import dari Excel')->icon(Heroicon::OutlinedArrowUpTray)
                    ->visible(fn () => auth()->user()->role === 'admin')
                    ->modalHeading('Import warga belajar dari Excel')
                    ->modalSubmitActionLabel('Import')
                    ->schema([
                        Text::make('Kolom wajib: Nama, NISN, Paket (A/B/C), Kelas (angka, misalnya 10). Opsional: No HP, Alamat, Email, Password. '
                            .'NISN yang sudah ada datanya diperbarui (password tidak diubah). Supaya angka 0 di depan NISN tidak hilang, '
                            .'format kolom NISN sebagai Teks di Excel.'),
                        FileUpload::make('file')->label('File Excel (.xlsx) atau CSV')->required()
                            ->disk('local')->directory('imports')
                            ->acceptedFileTypes([
                                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                                'text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel',
                            ])
                            ->maxSize(5120)
                            ->preserveFilenames(false),
                        TextInput::make('password')->label('Password awal untuk akun baru')->required()->minLength(6)
                            ->helperText('Dipakai kalau kolom Password kosong. Minta warga belajar ganti password di app setelah login.'),
                    ])
                    ->action(function (array $data) {
                        $path = Storage::disk('local')->path($data['file']);
                        try {
                            $r = StudentImport::run($path, $data['password']);
                        } catch (\Throwable $e) {
                            report($e);
                            $r = ['created' => 0, 'updated' => 0, 'errors' => ['File tidak bisa dibaca. Simpan ulang sebagai .xlsx lalu coba lagi.']];
                        } finally {
                            Storage::disk('local')->delete($data['file']);
                        }
                        $errors = count($r['errors']);
                        Notification::make()
                            ->title("Import selesai: {$r['created']} baru, {$r['updated']} diperbarui".($errors ? ", {$errors} dilewati" : ''))
                            ->body($errors ? implode("\n", array_slice($r['errors'], 0, 8)).($errors > 8 ? "\n..." : '') : null)
                            ->{$errors ? 'warning' : 'success'}()
                            ->persistent($errors > 0)
                            ->send();
                    }),
                Action::make('template')->label('Unduh template Excel')->icon(Heroicon::OutlinedDocumentArrowDown)
                    ->action(fn () => response()->download(StudentImport::template(), 'template-import-warga-belajar.xlsx')
                        ->deleteFileAfterSend()),
            ])->label('Import')->icon(Heroicon::OutlinedArrowUpTray)->button()->color('gray'),
            CreateAction::make(),
        ];
    }
}
