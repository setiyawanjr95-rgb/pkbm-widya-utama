<?php

namespace App\Http\Controllers;

use App\Filament\Pages\ReportCards;
use App\Models\Setting;
use App\Models\Student;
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

        $students = Student::inGroup(ReportCards::paketOf($data['kelas']), $data['kelas'])->with('user:id,name')
            ->when($data['student'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->get()->sortBy('user.name')->values();
        abort_if($students->isEmpty(), 404);

        return view('report-cards.print', [
            'cards' => $students->map(fn (Student $s) => ReportCard::forStudent($semester, $s, $courses)),
            'site' => Setting::allValues(),
            'semester' => $semester,
        ]);
    }
}
