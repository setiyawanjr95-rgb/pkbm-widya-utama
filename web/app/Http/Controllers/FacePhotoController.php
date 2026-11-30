<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Foto wajah (acuan & selfie absen) hanya bisa dilihat admin/tutor yang login di panel. */
class FacePhotoController extends Controller
{
    private function show(Request $request, ?string $path)
    {
        abort_unless($request->user()?->isStaff(), 403);
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Cache-Control' => 'private, no-store']);
    }

    public function reference(Request $request, Student $student)
    {
        return $this->show($request, $student->face_photo_path);
    }

    public function selfie(Request $request, Attendance $attendance)
    {
        return $this->show($request, $attendance->selfie_path);
    }
}
