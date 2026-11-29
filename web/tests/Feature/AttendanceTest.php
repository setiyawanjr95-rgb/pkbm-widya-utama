<?php

namespace Tests\Feature;

use App\Filament\Resources\Attendances\Pages\ManageAttendances;
use App\Filament\Resources\Schedules\Pages\ManageSchedules;
use App\Models\Course;
use App\Models\Schedule;
use App\Models\Student;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Carbon::setTestNow('2026-11-30 08:10:00');
        $this->course = Course::where('name', 'Matematika')->first();
        $this->token = $this->postJson('/api/login', ['username' => '1234567890', 'password' => 'siswa123'])->json('token');
    }

    private function schedule(string $date, string $start, string $end): Schedule
    {
        return Schedule::create(['course_id' => $this->course->id, 'date' => $date, 'start_time' => $start, 'end_time' => $end,
            'meeting_url' => 'https://meet.google.com/abc-defg-hij']);
    }

    private function attend(Schedule $s, array $data)
    {
        return $this->withToken($this->token)->post("/api/schedules/{$s->id}/attendance", $data, ['Accept' => 'application/json']);
    }

    private function listed(Schedule $s): array
    {
        return collect($this->withToken($this->token)->getJson('/api/schedules')->json('data'))->firstWhere('id', $s->id);
    }

    public function test_check_in_only_while_schedule_is_open(): void
    {
        $now = $this->schedule('2026-11-30', '08:00', '09:30');
        $later = $this->schedule('2026-11-30', '10:00', '11:00');

        $this->assertTrue($this->listed($now)['can_check_in']);
        $this->assertFalse($this->listed($later)['can_check_in']);
        $this->assertSame('https://meet.google.com/abc-defg-hij', $this->listed($now)['meeting_url']);

        $this->attend($later, ['status' => 'hadir'])->assertUnprocessable();
        $this->attend($now, ['status' => 'hadir'])->assertCreated()->assertJsonPath('data.attendance_status', 'hadir');
        $this->attend($now, ['status' => 'hadir'])->assertUnprocessable();
        $this->assertFalse($this->listed($now)['can_check_in']);
    }

    public function test_leave_needs_reason_and_keeps_proof(): void
    {
        Storage::fake('local');
        $s = $this->schedule('2026-12-01', '08:00', '09:30');

        $this->attend($s, ['status' => 'sakit'])->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->attend($s, ['status' => 'sakit', 'note' => 'Demam', 'proof' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf')])
            ->assertCreated()->assertJsonPath('data.attendance_status', 'sakit');

        Storage::disk('local')->assertExists($s->attendances()->first()->proof_path);
    }

    public function test_missed_schedule_counts_as_alpa(): void
    {
        $past = $this->schedule('2026-11-29', '08:00', '09:30');

        $this->assertSame('alpa', $this->listed($past)['attendance_status']);
        $this->assertFalse($this->listed($past)['can_request_leave']);
        $this->attend($past, ['status' => 'izin', 'note' => 'Lupa'])->assertUnprocessable();
    }

    public function test_schedule_without_attendance_never_counts_as_alpa(): void
    {
        $old = $this->schedule('2026-11-29', '08:00', '09:30');
        $old->update(['track_attendance' => false]);
        $today = $this->schedule('2026-11-30', '08:00', '09:30');
        $today->update(['track_attendance' => false]);

        $this->assertNull($this->listed($old)['attendance_status']);
        $this->assertFalse($this->listed($today)['can_check_in']);
        $this->attend($today, ['status' => 'hadir'])->assertUnprocessable();
    }

    public function test_other_group_schedule_is_rejected(): void
    {
        $other = Course::create(['name' => 'Tematik', 'paket' => 'Paket A', 'kelas' => 'Kelas 3']);
        $s = Schedule::create(['course_id' => $other->id, 'date' => '2026-11-30', 'start_time' => '08:00', 'end_time' => '09:30']);

        $this->attend($s, ['status' => 'hadir'])->assertNotFound();
    }

    public function test_admin_marks_attendance_and_exports_recap(): void
    {
        $this->actingAs(User::where('username', 'admin')->first());
        $s = $this->schedule('2026-11-30', '07:00', '07:45'); // sudah selesai, tabel admin default tampil mulai hari ini
        $student = Student::where('nisn', '1234567890')->first();

        Livewire::test(ManageSchedules::class)
            ->callAction(TestAction::make('attendance')->table($s), ['hadir' => [$student->id]])
            ->assertHasNoFormErrors();
        $this->assertDatabaseHas('attendances', ['schedule_id' => $s->id, 'student_id' => $student->id, 'status' => 'hadir', 'source' => 'admin']);

        Livewire::test(ManageAttendances::class)
            ->callAction('export', ['month' => '2026-11-15'])
            ->assertHasNoFormErrors()
            ->assertFileDownloaded('rekap-absensi-2026-11.csv');
    }
}
