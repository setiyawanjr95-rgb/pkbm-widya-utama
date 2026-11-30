<?php

namespace Tests\Feature;

use App\Filament\Resources\Students\Pages\ListStudents;
use App\Models\Attendance;
use App\Models\Course;
use App\Models\Schedule;
use App\Models\Student;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class FaceVerificationTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    private Student $student;

    private Schedule $schedule;

    /** Ciri wajah acuan; selfie "orang lain" tegak lurus (kemiripan 0). */
    private array $me;

    private array $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');
        Carbon::setTestNow('2026-11-30 08:10:00');
        $this->token = $this->postJson('/api/login', ['username' => '1234567890', 'password' => 'siswa123'])->json('token');
        $this->student = Student::where('nisn', '1234567890')->first();
        $this->schedule = Schedule::create(['course_id' => Course::where('name', 'Matematika')->value('id'),
            'date' => '2026-11-30', 'start_time' => '08:00', 'end_time' => '09:30']);
        $this->me = array_pad([1.0, 0.2], 128, 0.0);
        $this->other = array_pad([0.0, 0.0, 1.0], 128, 0.0);
        Http::fake(['*/embed' => fn () => is_int($this->embedResponse)
            ? Http::response('', $this->embedResponse)
            : Http::response($this->embedResponse)]);
    }

    /** Jawaban service wajah berikutnya (Http::fake dipasang sekali di setUp, isinya dibaca dari sini). */
    private array|int $embedResponse = 500;

    private function fakeFace(array $embedding, int $faces = 1): void
    {
        $this->embedResponse = ['faces' => $faces, 'embedding' => $faces ? $embedding : null];
    }

    private function send(string $uri, array $data)
    {
        return $this->withToken($this->token)->post($uri, $data, ['Accept' => 'application/json']);
    }

    private function checkIn()
    {
        return $this->send("/api/schedules/{$this->schedule->id}/attendance",
            ['status' => 'hadir', 'selfie' => UploadedFile::fake()->create('selfie.jpg', 80, 'image/jpeg')]);
    }

    private function enroll(array $extra = [])
    {
        return $this->send('/api/face', ['photo' => UploadedFile::fake()->create('wajah.jpg', 80, 'image/jpeg'), 'consent' => '1', ...$extra]);
    }

    public function test_enrollment_needs_consent_and_one_face_then_waits_for_admin(): void
    {
        $this->fakeFace($this->me);
        $this->send('/api/face', ['photo' => UploadedFile::fake()->create('wajah.jpg', 80, 'image/jpeg')])
            ->assertUnprocessable()->assertJsonValidationErrors('consent');

        $this->fakeFace($this->me, 0);
        $this->enroll()->assertUnprocessable()->assertJsonPath('message', fn ($m) => str_contains($m, 'tidak terdeteksi'));

        $this->fakeFace($this->me, 2);
        $this->enroll()->assertUnprocessable()->assertJsonPath('message', fn ($m) => str_contains($m, 'lebih dari satu'));

        $this->fakeFace($this->me);
        $this->enroll()->assertOk()->assertJsonPath('data.face_status', 'pending');
        $this->student->refresh();
        Storage::disk('local')->assertExists($this->student->face_photo_path);
        $this->assertNotNull($this->student->face_consent_at);

        // Belum disetujui admin: absen hadir ditolak
        $this->checkIn()->assertUnprocessable()->assertJsonPath('message', fn ($m) => str_contains($m, 'menunggu persetujuan'));
    }

    public function test_check_in_requires_matching_face(): void
    {
        $this->student->update(['face_status' => 'approved', 'face_embedding' => $this->me]);

        $this->send("/api/schedules/{$this->schedule->id}/attendance", ['status' => 'hadir'])
            ->assertUnprocessable()->assertJsonPath('message', 'Ambil selfie dulu untuk absen hadir.');

        $this->fakeFace($this->other);
        $this->checkIn()->assertUnprocessable()->assertJsonPath('message', fn ($m) => str_contains($m, 'tidak cocok'));
        $this->assertDatabaseCount('attendances', 0);

        $this->fakeFace(array_pad([0.95, 0.25, 0.05], 128, 0.0));
        $this->checkIn()->assertCreated()->assertJsonPath('data.attendance_status', 'hadir');
        $att = Attendance::first();
        $this->assertGreaterThan(0.9, $att->face_score);
        Storage::disk('local')->assertExists($att->selfie_path);
    }

    public function test_face_service_down_gives_clear_message_and_leave_needs_no_selfie(): void
    {
        $this->student->update(['face_status' => 'approved', 'face_embedding' => $this->me]);
        $this->embedResponse = 500;
        $this->checkIn()->assertStatus(503)->assertJsonPath('message', fn ($m) => str_contains($m, 'gangguan'));

        $this->send("/api/schedules/{$this->schedule->id}/attendance", ['status' => 'izin', 'note' => 'Kerja'])
            ->assertCreated()->assertJsonPath('data.attendance_status', 'izin');
    }

    public function test_admin_approves_and_rejects_face(): void
    {
        $this->fakeFace($this->me);
        $this->enroll()->assertOk();
        $this->student->refresh();
        $admin = User::where('username', 'admin')->first();
        $this->actingAs($admin);

        $this->get(route('faces.reference', $this->student))->assertOk();
        Livewire::test(ListStudents::class)
            ->assertSee('Menunggu persetujuan')
            ->callAction([TestAction::make('face')->table($this->student), TestAction::make('approveFace')]);
        $this->assertSame('approved', $this->student->refresh()->face_status);

        $path = $this->student->face_photo_path;
        Livewire::test(ListStudents::class)
            ->callAction([TestAction::make('face')->table($this->student), TestAction::make('rejectFace')], ['note' => 'Buram']);
        $this->student->refresh();
        $this->assertSame('rejected', $this->student->face_status);
        $this->assertNull($this->student->face_embedding);
        Storage::disk('local')->assertMissing($path);
        $this->assertSame('Buram', $this->student->face_note);

        // Warga belajar tidak bisa membuka foto lewat panel
        $this->actingAs($this->student->user)->get(route('faces.reference', $this->student))->assertForbidden();
    }

    public function test_old_selfies_are_pruned(): void
    {
        $this->student->update(['face_status' => 'approved', 'face_embedding' => $this->me]);
        $this->fakeFace($this->me);
        $this->checkIn()->assertCreated();
        $att = Attendance::first();

        Carbon::setTestNow(now()->addDays(91));
        $this->artisan('attendance:prune-selfies')->assertSuccessful();
        Storage::disk('local')->assertMissing($att->selfie_path);
        $this->assertNull($att->refresh()->selfie_path);
        $this->assertNotNull($att->face_score);
    }
}
