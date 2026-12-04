<?php

namespace Tests\Feature;

use App\Filament\Resources\Exams\Pages\CreateExam;
use App\Filament\Resources\Exams\Pages\EditExam;
use App\Filament\Resources\Exams\Pages\ListExams;
use App\Filament\Resources\Exams\RelationManagers\AttemptsRelationManager;
use App\Models\Course;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Grade;
use App\Models\Student;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class ExamTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    private Student $student;

    private Exam $exam;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Carbon::setTestNow('2026-12-10 08:00:00');
        $this->token = $this->postJson('/api/login', ['username' => '1234567890', 'password' => 'siswa123'])->json('token');
        $this->student = Student::where('nisn', '1234567890')->first();
        $this->exam = Exam::create([
            'course_id' => Course::where('name', 'Matematika')->value('id'),
            'title' => 'UTS Matematika',
            'opens_at' => '2026-12-10 07:00', 'closes_at' => '2026-12-10 12:00',
            'duration_minutes' => 60, 'max_attempts' => 1,
            'shuffle_questions' => false, 'shuffle_options' => false,
            'show_score' => true, 'review_after_close' => true, 'published' => true,
        ]);
        $this->exam->questions()->createMany([
            ['type' => 'pg', 'question' => '2 + 2 = ?', 'options' => ['3', '4', '5'], 'answer' => 1, 'points' => 2, 'sort' => 1],
            ['type' => 'bs', 'question' => 'Bumi itu bulat', 'answer' => true, 'points' => 1, 'sort' => 2],
            ['type' => 'isian', 'question' => 'Ibu kota Indonesia?', 'answer' => ['Jakarta', 'Nusantara'], 'points' => 1, 'sort' => 3],
        ]);
    }

    private function api(string $method, string $uri, array $data = [])
    {
        return $this->withToken($this->token)->json($method, '/api'.$uri, $data);
    }

    private function q(int $sort): int
    {
        return $this->exam->questions()->where('sort', $sort)->value('id');
    }

    public function test_full_flow_scores_on_server_and_goes_to_grades(): void
    {
        $this->api('GET', '/exams')->assertOk()
            ->assertJsonPath('data.0.status', 'dibuka')->assertJsonPath('data.0.can_start', true)
            ->assertJsonPath('data.0.question_count', 3);

        $start = $this->api('POST', "/exams/{$this->exam->id}/start")->assertCreated()
            ->assertJsonPath('data.remaining_seconds', 3600)
            ->assertJsonCount(3, 'data.questions')
            ->assertJsonMissingPath('data.questions.0.correct_answer');
        // Kunci jawaban tidak ikut terkirim: field answer berisi jawaban warga belajar (masih kosong).
        $this->assertNull($start->json('data.questions.0.answer'));
        $attempt = $start->json('data.attempt_id');

        $this->api('POST', "/exam-attempts/{$attempt}/answers", ['answers' => [$this->q(1) => '1']])->assertOk();
        // Jawaban tersimpan di server: dibuka ulang tetap ada.
        $this->api('GET', "/exam-attempts/{$attempt}")->assertJsonPath('data.questions.0.answer', '1');

        $this->api('POST', "/exam-attempts/{$attempt}/submit", ['answers' => [
            $this->q(2) => 'true', $this->q(3) => '  jakarta. ',
        ]])->assertOk()->assertJsonPath('data.score', 100);

        $this->assertSame(100, Grade::where('source_type', Exam::class)->value('score'));
        $this->api('GET', '/grades')->assertJsonPath('data.0.category', 'Ujian');
        $this->api('GET', '/exams')->assertJsonPath('data.0.status', 'selesai')->assertJsonPath('data.0.can_start', false);
    }

    public function test_attempt_limit_is_enforced(): void
    {
        $a = $this->api('POST', "/exams/{$this->exam->id}/start")->json('data.attempt_id');
        // Menekan Mulai lagi saat masih mengerjakan = lanjut ke percobaan yang sama.
        $this->api('POST', "/exams/{$this->exam->id}/start")->assertOk()->assertJsonPath('data.attempt_id', $a);
        $this->api('POST', "/exam-attempts/{$a}/submit")->assertOk()->assertJsonPath('data.score', 0);
        $this->api('POST', "/exams/{$this->exam->id}/start")->assertUnprocessable();
        $this->assertSame(1, ExamAttempt::count());
    }

    public function test_time_runs_out_and_attempt_is_finalized(): void
    {
        $a = $this->api('POST', "/exams/{$this->exam->id}/start")->json('data.attempt_id');
        $this->api('POST', "/exam-attempts/{$a}/answers", ['answers' => [$this->q(1) => '1']]);

        Carbon::setTestNow('2026-12-10 09:00:20'); // masih dalam toleransi 30 detik
        $this->api('POST', "/exam-attempts/{$a}/answers", ['answers' => [$this->q(2) => 'true']])->assertOk();

        Carbon::setTestNow('2026-12-10 09:05:00');
        $this->api('POST', "/exam-attempts/{$a}/answers", ['answers' => [$this->q(3) => 'Jakarta']])
            ->assertUnprocessable();
        $attempt = ExamAttempt::find($a);
        $this->assertEquals('2026-12-10 09:00:00', $attempt->submitted_at->toDateTimeString());
        $this->assertSame(75, $attempt->score); // 3 dari 4 poin
    }

    public function test_deadline_is_capped_by_closing_time(): void
    {
        Carbon::setTestNow('2026-12-10 11:30:00');
        $this->api('POST', "/exams/{$this->exam->id}/start")->assertJsonPath('data.remaining_seconds', 1800);
    }

    public function test_cannot_start_outside_window_or_unpublished(): void
    {
        Carbon::setTestNow('2026-12-10 06:00:00');
        $this->api('POST', "/exams/{$this->exam->id}/start")->assertUnprocessable();
        $this->api('GET', '/exams')->assertJsonPath('data.0.status', 'akan_datang');

        $this->exam->update(['published' => false]);
        $this->api('GET', '/exams')->assertJsonCount(0, 'data');
        Carbon::setTestNow('2026-12-10 08:00:00');
        $this->api('POST', "/exams/{$this->exam->id}/start")->assertNotFound();
    }

    public function test_other_students_attempt_is_hidden(): void
    {
        $a = $this->api('POST', "/exams/{$this->exam->id}/start")->json('data.attempt_id');
        $other = Student::create(['user_id' => User::create(['name' => 'Lain', 'username' => '999', 'password' => 'x', 'role' => 'student'])->id,
            'nisn' => '999', 'paket' => 'Paket C', 'kelas' => 'Kelas 12']);
        $token = $other->user->createToken('t')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson("/api/exam-attempts/{$a}")->assertNotFound();
    }

    public function test_review_only_after_close(): void
    {
        $a = $this->api('POST', "/exams/{$this->exam->id}/start")->json('data.attempt_id');
        $this->api('POST', "/exam-attempts/{$a}/submit", ['answers' => [$this->q(1) => '0']]);
        $this->api('GET', "/exam-attempts/{$a}/review")->assertForbidden();

        Carbon::setTestNow('2026-12-10 13:00:00');
        $this->api('GET', "/exam-attempts/{$a}/review")->assertOk()
            ->assertJsonPath('data.questions.0.your_answer', '3')
            ->assertJsonPath('data.questions.0.correct_answer', '4')
            ->assertJsonPath('data.questions.0.points', 0);
    }

    public function test_shuffled_options_still_score_by_original_index(): void
    {
        $this->exam->update(['shuffle_options' => true, 'shuffle_questions' => true]);
        $a = $this->api('POST', "/exams/{$this->exam->id}/start")->json('data');
        $pg = collect($a['questions'])->firstWhere('type', 'pg');
        $four = collect($pg['options'])->firstWhere('text', '4')['value'];
        $this->api('POST', "/exam-attempts/{$a['attempt_id']}/submit", ['answers' => [$pg['id'] => $four]])
            ->assertJsonPath('data.score', 50);
    }

    public function test_essay_waits_for_tutor_then_score_and_notification(): void
    {
        $essay = $this->exam->questions()->create(['type' => 'esai', 'question' => 'Jelaskan.', 'points' => 4, 'sort' => 4]);
        $a = $this->api('POST', "/exams/{$this->exam->id}/start")->json('data.attempt_id');
        $this->api('POST', "/exam-attempts/{$a}/submit", ['answers' => [
            $this->q(1) => '1', $this->q(2) => 'true', $this->q(3) => 'Jakarta', $essay->id => 'Karena ...',
        ]])->assertJsonPath('data.score', null)->assertJsonPath('data.waiting_grading', true);
        $this->assertSame(0, Grade::count());

        $admin = User::where('role', 'admin')->first();
        $this->actingAs($admin);
        Livewire::test(AttemptsRelationManager::class, ['ownerRecord' => $this->exam, 'pageClass' => EditExam::class])
            ->callAction(TestAction::make('check')->table(ExamAttempt::find($a)), ["essay_{$essay->id}" => 2])
            ->assertHasNoActionErrors();

        $this->assertSame(75, ExamAttempt::find($a)->score); // (4 + 2) / 8
        $this->assertSame(75, Grade::where('source_type', Exam::class)->value('score'));
        $this->assertDatabaseHas('student_notifications', ['student_id' => $this->student->id, 'title' => 'Ujian sudah dinilai']);
    }

    public function test_reset_lets_student_retake(): void
    {
        $a = $this->api('POST', "/exams/{$this->exam->id}/start")->json('data.attempt_id');
        $this->api('POST', "/exam-attempts/{$a}/submit");
        $this->assertSame(1, Grade::count());

        $this->actingAs(User::where('role', 'admin')->first());
        Livewire::test(AttemptsRelationManager::class, ['ownerRecord' => $this->exam, 'pageClass' => EditExam::class])
            ->callAction(TestAction::make('reset')->table(ExamAttempt::find($a)));

        $this->assertSame(0, Grade::count());
        $this->app['auth']->forgetGuards();
        $this->api('POST', "/exams/{$this->exam->id}/start")->assertCreated();
    }

    public function test_admin_creates_exam_with_all_question_types(): void
    {
        $this->actingAs(User::where('role', 'admin')->first());
        Livewire::test(ListExams::class)->assertOk();

        Livewire::test(CreateExam::class)
            ->fillForm([
                'course_id' => $this->exam->course_id,
                'title' => 'UAS',
                'opens_at' => '2026-12-11 08:00', 'closes_at' => '2026-12-11 12:00',
                'duration_minutes' => 90, 'max_attempts' => 1,
                'questions' => [
                    ['type' => 'pg', 'question' => 'Pilih B', 'points' => 1, 'options' => [['text' => 'a'], ['text' => 'b']], 'answer_pg' => '1'],
                    ['type' => 'bs', 'question' => 'Salah?', 'points' => 1, 'answer_bs' => '0'],
                    ['type' => 'isian', 'question' => 'Isi', 'points' => 1, 'answer_isian' => ['satu']],
                    ['type' => 'esai', 'question' => 'Esai', 'points' => 5],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $exam = Exam::where('title', 'UAS')->first();
        $q = $exam->questions->keyBy('type');
        $this->assertSame(1, $q['pg']->answer);
        $this->assertFalse($q['bs']->answer);
        $this->assertSame(['satu'], $q['isian']->answer);
        $this->assertNull($q['esai']->answer);
        $this->assertNull($q['bs']->options);

        Livewire::test(EditExam::class, ['record' => $exam->id])->assertOk()->assertSee('Jawaban yang diterima');
    }

    public function test_publishing_notifies_students_once(): void
    {
        $exam = Exam::create([...$this->exam->only(['course_id', 'opens_at', 'closes_at', 'duration_minutes']),
            'title' => 'Kuis Akhir', 'published' => false]);
        $before = $this->student->notifications()->where('type', 'ujian')->count();
        $exam->update(['published' => true]);
        $exam->update(['title' => 'Kuis Akhir 2']);
        $this->assertSame($before + 1, $this->student->notifications()->where('type', 'ujian')->count());
    }

    public function test_require_face_blocks_start_without_approved_face(): void
    {
        $this->exam->update(['require_face' => true]);
        $this->api('POST', "/exams/{$this->exam->id}/start")->assertUnprocessable()
            ->assertJsonPath('message', 'Daftarkan wajah dulu di Profil > Verifikasi Wajah sebelum mulai ujian.');
        $this->assertSame(0, ExamAttempt::count());
    }
}
