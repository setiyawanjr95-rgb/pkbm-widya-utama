<?php

namespace Tests\Feature;

use App\Filament\Pages\AttendanceRecap as AttendanceRecapPage;
use App\Filament\Resources\Schedules\Pages\ManageSchedules;
use App\Models\Attendance;
use App\Models\Course;
use App\Models\Schedule;
use App\Models\Student;
use App\Models\User;
use App\Support\Semester;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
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

        // Wajah warga belajar sudah disetujui, service wajah dipalsukan: selfie selalu cocok.
        Storage::fake('local');
        $face = array_pad([1.0], 128, 0.0);
        Student::where('nisn', '1234567890')->first()->update(['face_status' => 'approved', 'face_embedding' => $face]);
        Http::fake(['*/embed' => Http::response(['faces' => 1, 'embedding' => $face])]);
    }

    private function schedule(string $date, string $start, string $end): Schedule
    {
        return Schedule::create(['course_id' => $this->course->id, 'date' => $date, 'start_time' => $start, 'end_time' => $end,
            'meeting_url' => 'https://meet.google.com/abc-defg-hij']);
    }

    private function attend(Schedule $s, array $data)
    {
        if (($data['status'] ?? null) === 'hadir') {
            $data['selfie'] ??= UploadedFile::fake()->create('selfie.jpg', 80, 'image/jpeg');
        }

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

        Livewire::test(AttendanceRecapPage::class)
            ->assertSee('2026/2027 Ganjil')
            ->assertSee('Matematika')
            ->callAction('export')
            ->assertFileDownloaded('rekap-absensi-2026-2027-ganjil.csv');
    }

    public function test_semester_is_derived_from_date(): void
    {
        $ganjil = Semester::forDate(Carbon::parse('2026-11-30'));
        $this->assertSame('2026-1', $ganjil->key());
        $this->assertSame('2026/2027 Ganjil', $ganjil->label());
        $this->assertSame('2026-07-01', $ganjil->start()->toDateString());
        $this->assertSame('2026-12-31', $ganjil->end()->toDateString());

        $genap = Semester::forDate(Carbon::parse('2027-03-01'));
        $this->assertSame('2026-2', $genap->key());
        $this->assertSame('2027-01-01', $genap->start()->toDateString());
        $this->assertSame('2027-06-30', $genap->end()->toDateString());

        $this->assertSame(['2026-1', '2025-2', '2025-1'], array_slice(array_keys(Semester::options()), 0, 3));
        $this->assertSame('2026-1', Semester::fromKey('ngawur')->key());
    }

    /** Hadir 28 Nov, alpa 29 Nov, jadwal Juni masuk semester lalu, jadwal Desember belum dihitung. */
    private function seedSemester(): Student
    {
        Schedule::query()->delete();
        $student = Student::where('nisn', '1234567890')->first();
        $hadir = $this->schedule('2026-11-28', '08:00', '09:30');
        $this->schedule('2026-11-29', '08:00', '09:30');
        $june = $this->schedule('2026-06-15', '08:00', '09:30');
        $this->schedule('2026-12-05', '08:00', '09:30');
        foreach ([$hadir, $june] as $s) {
            Attendance::create(['schedule_id' => $s->id, 'student_id' => $student->id, 'status' => 'hadir', 'source' => 'admin']);
        }

        return $student;
    }

    public function test_student_gets_recap_per_course_per_semester(): void
    {
        $this->seedSemester();

        $res = $this->withToken($this->token)->getJson('/api/attendance-recap')->assertOk();
        $res->assertJsonPath('data.semester.key', '2026-1');
        $mtk = collect($res->json('data.courses'))->firstWhere('course_name', 'Matematika');
        $this->assertSame(['hadir' => 1, 'izin' => 0, 'sakit' => 0, 'alpa' => 1, 'total' => 2, 'percent' => 50],
            collect($mtk)->only(['hadir', 'izin', 'sakit', 'alpa', 'total', 'percent'])->all());
        $this->assertSame(0, collect($res->json('data.courses'))->firstWhere('course_name', 'IPA')['total']);

        $prev = $this->withToken($this->token)->getJson('/api/attendance-recap?semester=2025-2')->assertOk();
        $prev->assertJsonPath('data.semester.label', '2025/2026 Genap');
        $this->assertSame(1, collect($prev->json('data.courses'))->firstWhere('course_name', 'Matematika')['hadir']);
    }

    public function test_tutor_gets_course_recap_only_for_own_course(): void
    {
        $student = $this->seedSemester();
        $token = $this->postJson('/api/login', ['username' => 'andi', 'password' => 'tutor123'])->json('token');

        $res = $this->withToken($token)->getJson("/api/tutor/courses/{$this->course->id}/attendance-recap")->assertOk();
        $res->assertJsonPath('data.meetings', 2);
        $row = collect($res->json('data.students'))->firstWhere('student_id', $student->id);
        $this->assertSame([1, 1, 2, 50], [$row['hadir'], $row['alpa'], $row['total'], $row['percent']]);

        $bindo = Course::where('name', 'Bahasa Indonesia')->first();
        $this->withToken($token)->getJson("/api/tutor/courses/{$bindo->id}/attendance-recap")->assertNotFound();
    }
}
