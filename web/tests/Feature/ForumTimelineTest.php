<?php

namespace Tests\Feature;

use App\Filament\Resources\ForumTopics\Pages\ListForumTopics;
use App\Filament\Resources\ForumTopics\Pages\ViewForumTopic;
use App\Models\Assignment;
use App\Models\Course;
use App\Models\Exam;
use App\Models\ForumTopic;
use App\Models\Student;
use App\Models\StudentNotification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ForumTimelineTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;

    private Course $course;

    private User $tutor;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed();
        $this->student = Student::where('nisn', '1234567890')->first();
        $this->tutor = User::create(['name' => 'Bu Tutor', 'username' => 'bututor', 'password' => 'rahasia1', 'role' => 'tutor']);
        $this->course = Course::create(['name' => 'Sejarah', 'paket' => $this->student->paket, 'kelas' => $this->student->kelas, 'tutor_id' => $this->tutor->id]);
    }

    private function as(User $user)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('t')->plainTextToken);
    }

    public function test_student_topic_tutor_reply_and_answer_flow(): void
    {
        $s = $this->student->user;
        $topicId = $this->as($s)->post("/api/courses/{$this->course->id}/topics", [
            'title' => 'Kapan Proklamasi?', 'body' => 'Saya bingung tanggalnya.',
            'photo' => UploadedFile::fake()->createWithContent('soal.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==')),
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.answered', false)->json('data.id');
        $topic = ForumTopic::find($topicId);
        Storage::disk('public')->assertExists($topic->photo_path);

        $replyId = $this->as($this->tutor)->postJson("/api/topics/{$topicId}/replies", ['body' => '17 Agustus 1945'])
            ->assertCreated()->json('data.id');
        $this->assertDatabaseHas('student_notifications', ['student_id' => $this->student->id, 'title' => 'Balasan baru']);

        $this->as($this->tutor)->postJson("/api/replies/{$replyId}/answer")->assertOk()->assertJsonPath('data.is_answer', true);
        $this->as($this->tutor)->postJson("/api/topics/{$topicId}/moderate", ['pinned' => true])->assertOk()->assertJsonPath('data.pinned', true);

        $list = $this->as($s)->getJson("/api/courses/{$this->course->id}/topics")->assertOk()->json('data');
        $this->assertTrue($list[0]['answered']);
        $this->assertSame(1, $list[0]['replies_count']);
        $this->assertFalse($list[0]['can_moderate']);

        $detail = $this->as($s)->getJson("/api/topics/{$topicId}")->assertOk();
        $detail->assertJsonPath('data.replies.0.author.role', 'tutor')->assertJsonPath('data.replies.0.can_delete', false);

        // Siswa tidak boleh moderasi.
        $this->as($s)->postJson("/api/topics/{$topicId}/moderate", ['locked' => true])->assertForbidden();
    }

    public function test_tutor_topic_notifies_class_and_locked_topic_rejects_student_reply(): void
    {
        $id = $this->as($this->tutor)->postJson("/api/courses/{$this->course->id}/topics", ['title' => 'Diskusi minggu ini', 'body' => 'Apa arti merdeka?'])
            ->assertCreated()->json('data.id');
        $this->assertSame(1, StudentNotification::where('student_id', $this->student->id)->where('title', 'Diskusi baru')->count());

        $this->as($this->tutor)->postJson("/api/topics/{$id}/moderate", ['locked' => true])->assertOk();
        $this->as($this->student->user)->postJson("/api/topics/{$id}/replies", ['body' => 'Bebas'])->assertStatus(423);
    }

    public function test_access_is_limited_to_own_courses(): void
    {
        $other = Course::create(['name' => 'Lain', 'paket' => 'Paket A', 'kelas' => 'Kelas 1']);
        $this->as($this->student->user)->getJson("/api/courses/{$other->id}/topics")->assertNotFound();
        $this->as($this->tutor)->getJson("/api/courses/{$other->id}/topics")->assertNotFound();

        $courses = collect($this->as($this->tutor)->getJson('/api/forum/courses')->assertOk()->json('data'));
        $this->assertSame(['Sejarah'], $courses->pluck('name')->all());
    }

    public function test_student_can_delete_own_reply_but_not_others(): void
    {
        $topic = ForumTopic::create(['course_id' => $this->course->id, 'user_id' => $this->tutor->id, 'title' => 'T', 'body' => 'B']);
        $mine = $this->as($this->student->user)->postJson("/api/topics/{$topic->id}/replies", ['body' => 'punyaku'])->json('data.id');
        $theirs = $topic->replies()->create(['user_id' => $this->tutor->id, 'body' => 'punya tutor'])->id;

        $this->as($this->student->user)->deleteJson("/api/replies/{$theirs}")->assertForbidden();
        $this->as($this->student->user)->deleteJson("/api/replies/{$mine}")->assertOk();
        $this->as($this->student->user)->deleteJson("/api/topics/{$topic->id}")->assertForbidden();
        $this->as($this->tutor)->deleteJson("/api/topics/{$topic->id}")->assertOk();
        $this->assertDatabaseCount('forum_replies', 0);
    }

    public function test_timeline_merges_tasks_and_exams_with_status(): void
    {
        $late = Assignment::create(['course_id' => $this->course->id, 'title' => 'Tugas lewat', 'deadline' => now()->subDays(2)]);
        $done = Assignment::create(['course_id' => $this->course->id, 'title' => 'Tugas beres', 'deadline' => now()->addDay()]);
        Assignment::create(['course_id' => $this->course->id, 'title' => 'Tugas lama', 'deadline' => now()->subDays(30)]);
        $this->student->submissions()->create(['assignment_id' => $done->id, 'file_path' => 'x', 'file_name' => 'x.pdf', 'file_size' => 1]);
        Exam::create(['course_id' => $this->course->id, 'title' => 'UAS', 'opens_at' => now()->addDays(3),
            'closes_at' => now()->addDays(4), 'duration_minutes' => 60, 'published' => true]);
        Exam::create(['course_id' => $this->course->id, 'title' => 'Draft', 'opens_at' => now(),
            'closes_at' => now()->addDay(), 'duration_minutes' => 60, 'published' => false]);

        $items = collect($this->as($this->student->user)->getJson('/api/timeline')->assertOk()->json('data'))
            ->where('course_id', $this->course->id)->values();
        $this->assertSame(['Tugas lewat', 'Tugas beres', 'UAS'], $items->pluck('title')->all());
        $this->assertSame(['terlambat', 'selesai', 'akan_datang'], $items->pluck('status')->all());
        $this->assertSame($late->id, $items[0]['id']);
        $this->assertSame('ujian', $items[2]['type']);
    }

    public function test_panel_lists_and_views_topics_for_tutor_scope(): void
    {
        $mine = ForumTopic::create(['course_id' => $this->course->id, 'user_id' => $this->student->user_id, 'title' => 'Topik Sejarah', 'body' => 'Isi']);
        $other = Course::create(['name' => 'Lain', 'paket' => 'Paket A', 'kelas' => 'Kelas 1']);
        ForumTopic::create(['course_id' => $other->id, 'user_id' => $this->student->user_id, 'title' => 'Topik Lain', 'body' => 'Isi']);

        $this->actingAs($this->tutor);
        Livewire::test(ListForumTopics::class)->assertSee('Topik Sejarah')->assertDontSee('Topik Lain');
        Livewire::test(ViewForumTopic::class, ['record' => $mine->id])->assertSee('Isi');
    }
}
