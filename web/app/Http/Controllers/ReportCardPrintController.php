<?php

namespace App\Http\Controllers;

use App\Filament\Pages\ReportCards;
use App\Models\Setting;
use App\Support\ReportCard;
use App\Support\Semester;
use Illuminate\Http\Request;

/** Rapor siap cetak (A4, satu halaman per warga belajar). Simpan PDF lewat menu cetak browser. */
class ReportCardPrintController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();
        abort_unless($user?->isStaff(), 403);
        $data = $request->validate([
            'semester' => ['nullable', 'string'],
            'kelas' => ['required', 'string'],
            'student' => ['nullable', 'integer'],
        ]);
        $semester = Semester::fromKey($data['semester'] ?? null);
        $courses = $user->manageableCourses()->where('kelas', $data['kelas'])->orderBy('name')->get();

        $students = ReportCards::roster($semester, $data['kelas'])
            ->when($data['student'] ?? null, fn ($c, $id) => $c->where('id', (int) $id)->values());
        abort_if($students->isEmpty(), 404);

        return view('report-cards.print', [
            'cards' => $students->map(fn ($s) => ReportCard::forStudent($semester, $s, $courses)),
            'site' => Setting::allValues(),
            'semester' => $semester,
        ]);
    }
}
