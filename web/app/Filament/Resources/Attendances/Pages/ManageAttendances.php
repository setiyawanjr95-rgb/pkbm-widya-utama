<?php

namespace App\Filament\Resources\Attendances\Pages;

use App\Filament\Pages\AttendanceRecap;
use App\Filament\Resources\Attendances\AttendanceResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageAttendances extends ManageRecords
{
    protected static string $resource = AttendanceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('recap')->label('Rekap per semester')->icon(Heroicon::OutlinedChartBar)->color('gray')
                ->url(AttendanceRecap::getUrl()),
            CreateAction::make()->label('Isi absensi')
                ->mutateDataUsing(fn (array $data) => [...$data, 'source' => 'admin', 'checked_in_at' => now()]),
        ];
    }
}
