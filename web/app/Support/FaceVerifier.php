<?php

namespace App\Support;

use App\Models\Student;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

/**
 * Hubungan ke service pengenal wajah (face-service/face_service.py) dan pencocokan wajah.
 * Pesan error dibuat siap tampil ke warga belajar.
 */
class FaceVerifier
{
    /**
     * Ciri wajah (128 angka) dari satu foto. Gagal = abort 422 (foto) atau 503 (service mati).
     *
     * @return array<int, float>
     */
    public function embed(UploadedFile $photo, string $downHint = 'Minta tutor mengisi absen kamu.'): array
    {
        try {
            $res = Http::timeout(20)
                ->withBody(file_get_contents($photo->getRealPath()), $photo->getMimeType() ?: 'image/jpeg')
                ->post(rtrim(config('services.face.url'), '/').'/embed');
        } catch (ConnectionException) {
            abort(503, "Verifikasi wajah sedang gangguan. {$downHint}");
        }

        abort_if($res->serverError() || $res->status() === 404, 503, "Verifikasi wajah sedang gangguan. {$downHint}");
        abort_if($res->failed(), 422, 'Foto tidak bisa dibaca, coba ambil ulang.');
        abort_if(($res->json('faces') ?? 0) === 0, 422,
            'Wajah tidak terdeteksi. Pastikan wajah terlihat jelas, menghadap kamera, dan cahayanya cukup.');
        abort_if($res->json('faces') > 1, 422, 'Terdeteksi lebih dari satu wajah. Ambil foto sendirian.');

        return array_map('floatval', $res->json('embedding'));
    }

    /**
     * Selfie [$selfie] harus cocok dengan wajah acuan warga belajar yang sudah disetujui admin.
     * Dipakai untuk absen hadir dan mulai ujian. Mengembalikan skor kemiripan.
     */
    public function verifyStudent(Student $student, ?UploadedFile $selfie, string $action, string $downHint): float
    {
        abort_unless($student->face_status === 'approved' && $student->face_embedding, 422, match ($student->face_status) {
            'pending' => "Data wajah kamu masih menunggu persetujuan admin. {$downHint}",
            'rejected' => 'Data wajah kamu ditolak admin. Daftarkan ulang di Profil > Verifikasi Wajah.',
            default => "Daftarkan wajah dulu di Profil > Verifikasi Wajah sebelum {$action}.",
        });
        abort_unless($selfie !== null, 422, "Ambil selfie dulu untuk {$action}.");

        $score = self::similarity($this->embed($selfie, $downHint), $student->face_embedding);
        abort_unless(self::matches($score), 422,
            'Wajah tidak cocok dengan data wajah kamu. Coba lagi di tempat yang terang, wajah menghadap kamera tanpa masker/kacamata hitam.');

        return round($score, 3);
    }

    /** Kemiripan cosine dua ciri wajah: 1 = sama persis. */
    public static function similarity(array $a, array $b): float
    {
        $dot = $na = $nb = 0.0;
        foreach ($a as $i => $x) {
            $y = $b[$i] ?? 0.0;
            $dot += $x * $y;
            $na += $x * $x;
            $nb += $y * $y;
        }

        return $na > 0 && $nb > 0 ? $dot / (sqrt($na) * sqrt($nb)) : 0.0;
    }

    public static function matches(float $score): bool
    {
        return $score >= config('services.face.threshold');
    }
}
