<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Attendance;
use App\Models\Course;
use App\Models\Grade;
use App\Models\Schedule;
use App\Models\Student;
use App\Models\StudentNotification;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TutorApiTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    private Course $mtk;

    private Course $bindo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $login = $this->postJson('/api/login', ['username' => 'andi', 'password' => 'tutor123'])->assertOk();
        $login->assertJsonPath('user.role', 'tutor');
        $this->token = $login->json('token');
        $this->mtk = Course::where('name', 'Matematika')->first();
        $this->bindo = Course::where('name', 'Bahasa Indonesia')->first();
    }

    private function api(string $method, string $uri, array $data = [])
    {
        return $this->withToken($this->token)->json($method, '/api/tutor'.$uri, $data);
    }

    private function upload(string $uri, array $data)
    {
        return $this->withToken($this->token)->post('/api/tutor'.$uri, $data, ['Accept' => 'application/json']);
    }

    public function test_tutor_sees_only_own_courses(): void
    {
        $this->api('GET', '/courses')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.total_siswa', 1);
        $this->api('GET', "/courses/{$this->bindo->id}/materials")->assertNotFound();
        $this->api('GET', "/courses/{$this->mtk->id}/students")->assertJsonPath('data.0.nisn', '1234567890');
    }

    public function test_tutor_cannot_use_student_endpoints(): void
    {
        $this->withToken($this->token)->getJson('/api/courses')->assertForbidden();
    }

    public function test_admin_can_use_tutor_mode_for_all_courses(): void
    {
        $token = $this->postJson('/api/login', ['username' => 'admin', 'password' => 'admin12345'])
            ->assertOk()->assertJsonPath('user.role', 'admin')->json('token');
        $this->withToken($token)->getJson('/api/tutor/courses')->assertJsonCount(4, 'data');
    }

    public function test_create_update_delete_material(): void
    {
        Storage::fake('public');
        $id = $this->upload("/courses/{$this->mtk->id}/materials", [
            'title' => 'Bab 2', 'type' => 'pdf', 'description' => 'Fungsi',
            'file' => UploadedFile::fake()->create('bab2.pdf', 200, 'application/pdf'),
        ])->assertCreated()->assertJsonPath('data.attachment_name', 'bab2.pdf')->json('data.id');
        $this->assertTrue(StudentNotification::where('type', 'materi')->where('body', 'like', '%Bab 2%')->exists());

        $this->upload("/materials/{$id}", ['type' => 'video'])->assertUnprocessable(); // video wajib link
        $this->upload("/materials/{$id}", ['title' => 'Bab 2 – Fungsi', 'type' => 'video', 'url' => 'https://youtu.be/x'])
            ->assertOk()->assertJsonPath('data.title', 'Bab 2 – Fungsi')->assertJsonPath('data.type', 'video');

        $this->api('DELETE', "/materials/{$id}")->assertOk();
        $this->assertDatabaseMissing('learning_materials', ['id' => $id]);
    }

    public function test_cannot_create_material_in_other_course(): void
    {
        $this->upload("/courses/{$this->bindo->id}/materials", ['title' => 'X', 'type' => 'video', 'url' => 'https://a.b'])
            ->assertNotFound();
    }

    public function test_create_assignment_then_grade_submission(): void
    {
        Storage::fake('local');
        $a = $this->upload("/courses/{$this->mtk->id}/assignments", [
            'title' => 'PR Fungsi', 'instruction' => 'Kerjakan', 'deadline' => now()->addDays(3)->toIso8601String(),
        ])->assertCreated()->json('data');
        $this->assertSame(1, $a['total_siswa']);

        $student = Student::first();
        $file = UploadedFile::fake()->create('jawab.pdf', 50, 'application/pdf');
        $sub = Submission::create(['assignment_id' => $a['id'], 'student_id' => $student->id,
            'file_path' => $file->store("submissions/{$a['id']}", 'local'), 'file_name' => 'jawab.pdf', 'file_size' => 51200]);

        $row = $this->api('GET', "/assignments/{$a['id']}/submissions")->assertOk()->json('data.0');
        $this->assertSame($sub->id, $row['submission']['id']);
        $this->get($row['submission']['file_url'])->assertOk()->assertDownload("{$student->nisn}_jawab.pdf");
        $this->get("/api/tutor/submissions/{$sub->id}/file")->assertForbidden(); // tanpa tanda tangan

        $this->api('POST', "/submissions/{$sub->id}/grade", ['score' => 101])->assertUnprocessable();
        $this->api('POST', "/submissions/{$sub->id}/grade", ['score' => 88, 'feedback' => 'Bagus'])->assertOk();
        $this->assertSame(88, Grade::where('source_type', Submission::class)->where('source_id', $sub->id)->value('score'));
        $this->api('GET', "/courses/{$this->mtk->id}/assignments")->assertJsonPath('data.0.belum_dinilai', 0);
    }

    public function test_cannot_grade_submission_of_other_course(): void
    {
        $sub = Submission::create(['assignment_id' => $this->bindo->assignments()->first()->id,
            'student_id' => Student::first()->id, 'file_path' => 'x', 'file_name' => 'x.pdf', 'file_size' => 1]);
        $this->api('POST', "/submissions/{$sub->id}/grade", ['score' => 90])->assertNotFound();
    }

    public function test_tutor_fills_attendance(): void
    {
        $schedule = $this->mtk->schedules()->first();
        $student = Student::first();
        $this->api('GET', '/schedules')->assertOk()->assertJsonPath('data.0.course_id', $this->mtk->id);
        $this->api('GET', "/schedules/{$schedule->id}/attendance")->assertJsonPath('data.students.0.student_id', $student->id);

        $this->api('POST', "/schedules/{$schedule->id}/attendance", ['statuses' => [$student->id => 'bolos']])->assertUnprocessable();
        $this->api('POST', "/schedules/{$schedule->id}/attendance", ['statuses' => [$student->id => 'sakit', 9999 => 'hadir']])
            ->assertOk()->assertJsonPath('data.students.0.status', 'sakit');
        $att = Attendance::where('schedule_id', $schedule->id)->sole();
        $this->assertSame('tutor', $att->source);

        $other = Schedule::where('course_id', $this->bindo->id)->first();
        $this->api('GET', "/schedules/{$other->id}/attendance")->assertNotFound();
    }

    public function test_announcement_goes_only_to_course_class(): void
    {
        $other = Student::create(['user_id' => User::create(['name' => 'Budi', 'username' => 'budi',
            'password' => 'x12345678', 'role' => 'student'])->id, 'nisn' => '999', 'paket' => 'Paket C', 'kelas' => 'Kelas 11']);

        $this->api('POST', '/announcements', ['title' => 'Kuis besok', 'body' => 'Siapkan diri'])->assertUnprocessable();
        $this->api('POST', '/announcements', ['title' => 'Kuis besok', 'body' => 'Siapkan diri', 'course_id' => $this->bindo->id])
            ->assertNotFound();
        $id = $this->api('POST', '/announcements', ['title' => 'Kuis besok', 'body' => 'Siapkan diri', 'course_id' => $this->mtk->id])
            ->assertCreated()->json('data.id');

        $this->assertTrue(Student::first()->notifications()->where('title', 'Kuis besok')->exists());
        $this->assertFalse($other->notifications()->where('title', 'Kuis besok')->exists());
        $this->assertSame(0, Announcement::visibleTo($other)->where('id', $id)->count());

        $this->api('GET', '/announcements')->assertJsonCount(1, 'data')->assertJsonPath('data.0.target', 'Paket C Kelas 12');
        $adminAnnouncement = Announcement::first();
        $this->api('DELETE', "/announcements/{$adminAnnouncement->id}")->assertForbidden();
        $this->api('DELETE', "/announcements/{$id}")->assertOk();
    }
}
