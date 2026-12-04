<?php

namespace Tests\Feature;

use App\Filament\Pages\ReportCards;
use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Models\Course;
use App\Models\Grade;
use App\Models\ReportNote;
use App\Models\Student;
use App\Models\User;
use App\Support\ReportCard;
use App\Support\Semester;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class ReportCardTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;

    private Course $math;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Grade::query()->delete(); // mulai dari nilai kosong supaya hitungan pasti
        $this->student = Student::where('nisn', '1234567890')->first();
        $this->math = Course::where('name', 'Matematika')->first();
        $this->math->update(['weight_tugas' => 30, 'weight_kuis' => 20, 'weight_ujian' => 50, 'kkm' => 75]);
    }

    private function grade(string $category, int $score, string $date = '2026-10-01', ?Course $course = null): void
    {
        Carbon::setTestNow($date);
        Grade::create(['student_id' => $this->student->id, 'course_id' => ($course ?? $this->math)->id,
            'category' => $category, 'title' => $category, 'score' => $score]);
        Carbon::setTestNow('2026-12-05 10:00');
    }

    private function semester(): Semester
    {
        return Semester::fromKey('2026-1');
    }

    public function test_weighted_final_score_and_predicate(): void
    {
        $this->grade('Tugas', 80);
        $this->grade('Tugas', 90); // rata-rata tugas 85
        $this->grade('Kuis', 70);
        $this->grade('Ujian', 90);
        $row = ReportCard::forStudent($this->semester(), $this->student)['rows']->firstWhere('course.id', $this->math->id);

        $this->assertEquals(85, $row['tugas']);
        $this->assertSame(85, $row['final']); // 85*.3 + 70*.2 + 90*.5 = 84.5 -> 85
        $this->assertSame('B', $row['predicate']);
    }

    public function test_missing_category_weight_is_redistributed(): void
    {
        $this->grade('Tugas', 60);
        $this->grade('Ujian', 100); // tanpa kuis: (60*30 + 100*50) / 80 = 85
        $row = ReportCard::forStudent($this->semester(), $this->student)['rows']->firstWhere('course.id', $this->math->id);
        $this->assertNull($row['kuis']);
        $this->assertSame(85, $row['final']);
    }

    public function test_only_grades_in_semester_count(): void
    {
        $this->grade('Ujian', 50, '2026-06-20'); // semester genap sebelumnya
        $this->grade('Ujian', 90, '2026-09-01');
        $row = ReportCard::forStudent($this->semester(), $this->student)['rows']->firstWhere('course.id', $this->math->id);
        $this->assertSame(90, $row['final']);

        $prev = ReportCard::forStudent(Semester::fromKey('2025-2'), $this->student)['rows']->firstWhere('course.id', $this->math->id);
        $this->assertSame(50, $prev['final']);
        $this->assertSame('D', $prev['predicate']); // di bawah KKM 75
    }

    public function test_predicates(): void
    {
        $this->assertSame('A', ReportCard::predicate(90, 70));
        $this->assertSame('B', ReportCard::predicate(89, 70));
        $this->assertSame('C', ReportCard::predicate(70, 70));
        $this->assertSame('D', ReportCard::predicate(69, 70));
        $this->assertSame('D', ReportCard::predicate(85, 90)); // di bawah KKM tetap D
        $this->assertNull(ReportCard::predicate(null, 70));
    }

    public function test_student_api_report_card(): void
    {
        $this->grade('Ujian', 88);
        ReportNote::create(['student_id' => $this->student->id, 'semester' => '2026-1', 'note' => 'Pertahankan.']);
        $token = $this->postJson('/api/login', ['username' => '1234567890', 'password' => 'siswa123'])->json('token');

        $res = $this->withToken($token)->getJson('/api/report-card?semester=2026-1')->assertOk()
            ->assertJsonPath('data.semester.key', '2026-1')
            ->assertJsonPath('data.note', 'Pertahankan.')
            ->assertJsonStructure(['data' => ['courses' => [['course_name', 'final', 'predicate', 'weights']], 'attendance' => ['sakit', 'izin', 'alpa']]]);
        $math = collect($res->json('data.courses'))->firstWhere('course_name', 'Matematika');
        $this->assertSame(88, $math['final']);
        $this->assertSame('Baik', $math['predicate_label']);
        $this->assertEquals(88, $res->json('data.average'));
    }

    public function test_admin_page_print_export_and_note(): void
    {
        $this->grade('Ujian', 95);
        $this->actingAs(User::where('role', 'admin')->first());

        Livewire::test(ReportCards::class)
            ->set('filters.semester', '2026-1')->set('filters.kelas', 'Kelas 12')
            ->assertSee($this->student->user->name)->assertSee('95')
            ->callAction('note', ['note' => 'Rajin belajar.'], ['student' => $this->student->id])
            ->assertHasNoActionErrors()
            ->call('export')->assertFileDownloaded();
        $this->assertSame('Rajin belajar.', ReportNote::where('student_id', $this->student->id)->value('note'));

        $this->get(route('report-cards.print', ['semester' => '2026-1', 'kelas' => 'Kelas 12', 'student' => $this->student->id]))
            ->assertOk()->assertSee('LAPORAN HASIL BELAJAR')->assertSee($this->student->user->name)
            ->assertSee('Rajin belajar.')->assertSee('A (Sangat baik)');
        $this->get(route('report-cards.print', ['semester' => '2026-1', 'kelas' => 'Kelas 12']))->assertOk();
    }

    public function test_print_requires_staff(): void
    {
        $this->actingAs($this->student->user);
        $this->get(route('report-cards.print', ['kelas' => 'Kelas 12']))->assertForbidden();
    }

    public function test_course_weights_must_total_100(): void
    {
        $this->actingAs(User::where('role', 'admin')->first());
        Livewire::test(EditCourse::class, ['record' => $this->math->id])
            ->fillForm(['weight_tugas' => 50, 'weight_kuis' => 30, 'weight_ujian' => 30])
            ->call('save')->assertHasFormErrors(['weight_ujian']);
        Livewire::test(EditCourse::class, ['record' => $this->math->id])
            ->fillForm(['weight_tugas' => 40, 'weight_kuis' => 0, 'weight_ujian' => 60, 'kkm' => 65])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame(60, $this->math->fresh()->weight_ujian);
    }
}
