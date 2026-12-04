<?php

namespace Tests\Feature;

use App\Filament\Pages\LearningProgressPage;
use App\Models\Course;
use App\Models\Exam;
use App\Models\LearningMaterial;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LearningProgressTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    private Student $student;

    private Course $course;

    /** @var array<int, LearningMaterial> */
    private array $m = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->token = $this->postJson('/api/login', ['username' => '1234567890', 'password' => 'siswa123'])->json('token');
        $this->student = Student::where('nisn', '1234567890')->first();
        $this->course = Course::create(['name' => 'Sejarah', 'paket' => $this->student->paket, 'kelas' => $this->student->kelas]);
        $this->m[1] = LearningMaterial::create(['course_id' => $this->course->id, 'title' => 'Bab 1', 'type' => 'pdf', 'sort' => 1]);
        $this->m[2] = LearningMaterial::create(['course_id' => $this->course->id, 'title' => 'Kuis Bab 1', 'type' => 'quiz', 'sort' => 2, 'min_score' => 70]);
        $this->m[2]->questions()->createMany([
            ['question' => 'A?', 'options' => ['x', 'y'], 'answer' => 0, 'sort' => 1],
            ['question' => 'B?', 'options' => ['x', 'y'], 'answer' => 1, 'sort' => 2],
        ]);
        $this->m[3] = LearningMaterial::create(['course_id' => $this->course->id, 'title' => 'Bab 2', 'type' => 'video', 'url' => 'https://youtu.be/x', 'sort' => 3]);
    }

    private function api(string $method, string $uri, array $data = [])
    {
        return $this->withToken($this->token)->json($method, '/api'.$uri, $data);
    }

    private function materials(): array
    {
        return collect($this->api('GET', "/courses/{$this->course->id}/materials")->assertOk()->json('data'))->keyBy('id')->all();
    }

    public function test_quiz_below_min_score_is_not_done(): void
    {
        $this->api('POST', "/materials/{$this->m[2]->id}/quiz", ['answers' => [
            $this->m[2]->questions[0]->id => 0, $this->m[2]->questions[1]->id => 0,
        ]])->assertOk()->assertJsonPath('data.score', 50)->assertJsonPath('data.passed', false)->assertJsonPath('data.min_score', 70);
        $this->assertFalse($this->materials()[$this->m[2]->id]['done']);

        $this->api('POST', "/materials/{$this->m[2]->id}/quiz", ['answers' => [
            $this->m[2]->questions[0]->id => 0, $this->m[2]->questions[1]->id => 1,
        ]])->assertJsonPath('data.passed', true);
        $this->assertTrue($this->materials()[$this->m[2]->id]['done']);
    }

    public function test_quiz_cannot_be_marked_done_by_button(): void
    {
        $this->api('POST', "/materials/{$this->m[2]->id}/complete")->assertUnprocessable();
        $this->api('POST', "/materials/{$this->m[1]->id}/complete")->assertOk();
    }

    public function test_h5p_without_min_score_completes_on_open_but_with_min_score_needs_score(): void
    {
        $free = LearningMaterial::create(['course_id' => $this->course->id, 'title' => 'Flashcard', 'type' => 'h5p', 'sort' => 4]);
        $this->api('POST', "/materials/{$free->id}/complete")->assertOk();

        $scored = LearningMaterial::create(['course_id' => $this->course->id, 'title' => 'Latihan', 'type' => 'h5p', 'sort' => 5, 'min_score' => 80]);
        $scored->forceFill(['h5p_dir' => 'h5p/dummy'])->saveQuietly(); // anggap paket H5P sudah dibongkar
        $this->api('POST', "/materials/{$scored->id}/complete")->assertUnprocessable();
        $this->api('POST', "/materials/{$scored->id}/h5p-result", ['score' => 6, 'max' => 10])->assertJsonPath('data.passed', false);
        $this->api('POST', "/materials/{$scored->id}/h5p-result", ['score' => 9, 'max' => 10])->assertJsonPath('data.passed', true);
        $this->assertTrue($this->materials()[$scored->id]['done']);
    }

    public function test_sequential_course_locks_until_previous_done(): void
    {
        $this->course->update(['sequential' => true]);
        $list = $this->materials();
        $this->assertFalse($list[$this->m[1]->id]['locked']);
        $this->assertTrue($list[$this->m[2]->id]['locked']);
        $this->assertSame('Selesaikan dulu: Bab 1', $list[$this->m[3]->id]['lock_reason']);

        $this->api('GET', "/materials/{$this->m[2]->id}/quiz")->assertStatus(423);
        $this->api('POST', "/materials/{$this->m[3]->id}/complete")->assertStatus(423);

        $this->api('POST', "/materials/{$this->m[1]->id}/complete")->assertOk();
        $list = $this->materials();
        $this->assertFalse($list[$this->m[2]->id]['locked']);
        $this->assertSame('Selesaikan dulu: Kuis Bab 1', $list[$this->m[3]->id]['lock_reason']);
        $this->api('GET', "/materials/{$this->m[2]->id}/quiz")->assertOk();
    }

    public function test_non_sequential_course_has_no_locks(): void
    {
        $this->assertFalse(collect($this->materials())->contains(fn ($m) => $m['locked']));
    }

    public function test_exam_requires_all_materials(): void
    {
        $exam = Exam::create(['course_id' => $this->course->id, 'title' => 'UAS Sejarah',
            'opens_at' => now()->subHour(), 'closes_at' => now()->addHour(), 'duration_minutes' => 30,
            'require_materials' => true, 'published' => true]);
        $exam->questions()->create(['type' => 'bs', 'question' => 'Benar?', 'answer' => true, 'points' => 1]);

        $item = collect($this->api('GET', '/exams')->json('data'))->firstWhere('id', $exam->id);
        $this->assertFalse($item['can_start']);
        $this->assertSame(3, $item['materials_remaining']);
        $this->api('POST', "/exams/{$exam->id}/start")->assertUnprocessable()
            ->assertJsonPath('message', 'Selesaikan dulu semua materi Sejarah (3 materi lagi) sebelum mulai ujian.');

        $this->student->completedMaterials()->sync([$this->m[1]->id, $this->m[2]->id, $this->m[3]->id]);
        $this->api('POST', "/exams/{$exam->id}/start")->assertCreated();
    }

    public function test_tutor_sees_student_progress(): void
    {
        $this->student->completedMaterials()->sync([$this->m[1]->id]);
        $admin = User::where('role', 'admin')->first();
        $token = $admin->createToken('t')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $row = collect($this->withToken($token)->getJson("/api/tutor/courses/{$this->course->id}/students")->assertOk()->json('data'))
            ->firstWhere('id', $this->student->id);
        $this->assertSame(1, $row['materials_done']);
        $this->assertSame(3, $row['materials_total']);
        $this->assertSame(33, $row['progress']);
        $this->assertNotNull($row['last_done_at']);
    }

    public function test_panel_progress_page(): void
    {
        $this->student->completedMaterials()->sync([$this->m[1]->id]);
        $this->actingAs(User::where('role', 'admin')->first());
        Livewire::test(LearningProgressPage::class)
            ->set('filters.course', $this->course->id)
            ->assertSee($this->student->user->name)->assertSee('1/3 · 33%')->assertSee('Bab 2');
    }
}
