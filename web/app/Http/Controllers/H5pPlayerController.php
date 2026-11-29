<?php

namespace App\Http\Controllers;

use App\Models\LearningMaterial;

/**
 * Halaman pemutar H5P yang dibuka app (WebView di Android/iOS, iframe di versi web).
 * Tidak butuh login: isinya sama dengan file materi di /storage yang memang publik.
 * Skor dikirim ke app lewat JS channel / postMessage, lalu app yang menyimpannya via API.
 */
class H5pPlayerController extends Controller
{
    public function __invoke(LearningMaterial $material)
    {
        abort_unless($material->hasH5p(), 404);

        return response()
            ->view('h5p.player', ['material' => $material])
            ->header('Cache-Control', 'no-cache');
    }
}
