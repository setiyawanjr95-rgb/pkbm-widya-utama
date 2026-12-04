<?php

namespace Tests\Feature;

use App\Filament\Pages\ClassPromotions;
use App\Filament\Resources\Students\Pages\ListStudents;
use App\Models\Course;
use App\Models\Grade;
use App\Models\Student;
use App\Models\User;
use App\Support\ClassPromotion;
use App\Support\ReportCard;
use App\Support\Semester;
use App\Support\StudentImport;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class ClassPromotionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-20 09:00'); // akhir tahun ajaran 2025/2026
        $this->seed();
        $this->admin = User::where('role', 'admin')->first();
    }

    private function makeStudent(string $nisn, string $paket, string $kelas): Student
    {
        $u = User::create(['name' => "Siswa {$nisn}", 'password' => 'rahasia1', 'role' => 'student']);

        return Student::create(['user_id' => $u->id, 'nisn' => $nisn, 'paket' => $paket, 'kelas' => $kelas, 'active' => true]);
    }

    public function test_creating_student_records_current_year_class(): void
    {
        $s = $this->makeStudent('111', 'Paket B', 'Kelas 8');
        $this->assertDatabaseHas('student_class_histories', ['student_id' => $s->id, 'academic_year' => 2025, 'kelas' => 'Kelas 8']);
    }

    public function test_promotion_moves_up_keeps_back_and_graduates(): void
    {
        $up = $this->makeStudent('201', 'Paket B', 'Kelas 8');
        $stay = $this->makeStudent('202', 'Paket B', 'Kelas 8');
        $grad = $this->makeStudent('203', 'Paket B', 'Kelas 9');

        $this->assertSame('naik', ClassPromotion::defaultResult($up));
        $this->assertSame('lulus', ClassPromotion::defaultResult($grad));

        $count = ClassPromotion::run(2025, [$up->id => 'naik', $stay->id => 'tinggal', $grad->id => 'naik']);
        $this->assertSame(['naik' => 1, 'tinggal' => 1, 'lulus' => 1], $count);

        $this->assertSame('Kelas 9', $up->fresh()->kelas);
        $this->assertSame('Kelas 8', $stay->fresh()->kelas);
        $this->assertFalse($grad->fresh()->active);
        $this->assertNotNull($grad->fresh()->graduated_at);

        $this->assertDatabaseHas('student_class_histories', ['student_id' => $up->id, 'academic_year' => 2025, 'kelas' => 'Kelas 8', 'result' => 'naik']);
        $this->assertDatabaseHas('student_class_histories', ['student_id' => $up->id, 'academic_year' => 2026, 'kelas' => 'Kelas 9']);
        $this->assertDatabaseHas('student_class_histories', ['student_id' => $stay->id, 'academic_year' => 2026, 'kelas' => 'Kelas 8']);
        $this->assertDatabaseMissing('student_class_histories', ['student_id' => $grad->id, 'academic_year' => 2026]);

        // Diproses lagi: tidak naik dua kali.
        ClassPromotion::run(2025, [$up->id => 'naik']);
        $this->assertSame('Kelas 9', $up->fresh()->kelas);
    }

    public function test_last_year_report_card_keeps_old_class_courses(): void
    {
        $s = $this->makeStudent('301', 'Paket C', 'Kelas 11');
        $c11 = Course::create(['name' => 'Kimia 11', 'paket' => 'Paket C', 'kelas' => 'Kelas 11']);
        $c12 = Course::create(['name' => 'Kimia 12', 'paket' => 'Paket C', 'kelas' => 'Kelas 12']);
        Grade::create(['student_id' => $s->id, 'course_id' => $c11->id, 'category' => 'Ujian', 'title' => 'UAS', 'score' => 88]);

        ClassPromotion::run(2025, [$s->id => 'naik']);
        $s->refresh();
        $this->assertSame('Kelas 12', $s->kelas);

        $last = ReportCard::forStudent(Semester::fromKey('2025-2'), $s);
        $this->assertSame(['Kimia 11'], $last['rows']->pluck('course.name')->all());
        $this->assertSame(88, $last['rows']->first()['final']);

        Carbon::setTestNow('2026-08-01');
        $now = ReportCard::forStudent(Semester::current(), $s->fresh());
        $this->assertContains('Kimia 12', $now['rows']->pluck('course.name')->all());
        $this->assertNotContains('Kimia 11', $now['rows']->pluck('course.name')->all());
        $this->assertNotNull($c12);
    }

    public function test_admin_promotion_page(): void
    {
        $s = $this->makeStudent('401', 'Paket A', 'Kelas 3');
        $this->actingAs($this->admin);
        Livewire::test(ClassPromotions::class)
            ->set('filters.year', 2025)->set('filters.kelas', 'Kelas 3')
            ->assertSee($s->user->name)->assertSee('Naik ke Kelas 4')
            ->assertSet("decisions.{$s->id}", 'naik')
            ->set("decisions.{$s->id}", 'tinggal')
            ->callAction('process')
            ->assertNotified();
        $this->assertDatabaseHas('student_class_histories', ['student_id' => $s->id, 'academic_year' => 2025, 'result' => 'tinggal']);
    }

    public function test_tutor_cannot_open_promotion_page(): void
    {
        $tutor = User::create(['name' => 'Tutor', 'username' => 'tutorx', 'password' => 'rahasia1', 'role' => 'tutor']);
        $this->actingAs($tutor)->get(ClassPromotions::getUrl())->assertForbidden();
    }

    private function xlsx(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        $w = new Writer;
        $w->openToFile($path);
        foreach ($rows as $r) {
            $w->addRow(Row::fromValues($r));
        }
        $w->close();

        return $path;
    }

    public function test_import_creates_updates_and_reports_errors(): void
    {
        $existing = $this->makeStudent('0099', 'Paket B', 'Kelas 7');
        $path = $this->xlsx([
            ['Nama', 'NISN', 'Paket', 'Kelas', 'No HP', 'Alamat', 'Email', 'Password'],
            ['Budi Baru', '0012345678', 'C', '10', '0812', 'Jl. A', '', ''],
            ['Ani Baru', '555', 'Paket A', 'Kelas 2', '', '', 'ani@example.com', 'aniani1'],
            ['Nama Lama Diubah', '0099', 'b', 'VIII', '', '', '', ''],
            ['Salah Kelas', '777', 'A', '10', '', '', '', ''],
            ['', '888', 'A', '1', '', '', '', ''],
            ['', '', '', '', '', '', '', ''],
        ]);

        $r = StudentImport::run($path, 'awal123');
        $this->assertSame(2, $r['created']);
        $this->assertSame(1, $r['updated']);
        $this->assertCount(2, $r['errors']);
        $this->assertStringContainsString('Baris 5', $r['errors'][0]);

        $budi = Student::where('nisn', '0012345678')->first();
        $this->assertSame('Kelas 10', $budi->kelas);
        $this->assertTrue(Hash::check('awal123', $budi->user->password));
        $this->assertTrue(Hash::check('aniani1', Student::where('nisn', '555')->first()->user->password));
        $this->assertSame('Kelas 8', $existing->fresh()->kelas);
        $this->assertSame('Nama Lama Diubah', $existing->fresh()->user->name);
        $this->assertTrue(Hash::check('rahasia1', $existing->fresh()->user->password));

        // Akun hasil import bisa login pakai NISN.
        $this->postJson('/api/login', ['username' => '0012345678', 'password' => 'awal123'])->assertOk();
    }

    public function test_import_csv_with_semicolon(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'imp').'.csv';
        file_put_contents($path, "\xEF\xBB\xBFNama;NISN;Paket;Kelas\nCici;9001;B;9\n");
        $r = StudentImport::run($path, 'awal123');
        $this->assertSame(1, $r['created']);
        $this->assertSame('Kelas 9', Student::where('nisn', '9001')->value('kelas'));
    }

    public function test_import_action_and_template_in_panel(): void
    {
        $this->actingAs($this->admin);
        $file = UploadedFile::fake()->createWithContent('siswa.xlsx', file_get_contents($this->xlsx([
            ['Nama', 'NISN', 'Paket', 'Kelas'], ['Dodi', '4242', 'C', '11'],
        ])));
        Livewire::test(ListStudents::class)
            ->callAction(TestAction::make('import'), ['file' => $file, 'password' => 'awal123'])
            ->assertHasNoActionErrors()
            ->assertNotified();
        $this->assertDatabaseHas('students', ['nisn' => '4242', 'kelas' => 'Kelas 11']);

        Livewire::test(ListStudents::class)->callAction(TestAction::make('template'))->assertFileDownloaded('template-import-warga-belajar.xlsx');
    }

    public function test_paket_and_kelas_parsing(): void
    {
        $this->assertSame('Paket C', StudentImport::paket('paket c'));
        $this->assertSame('Paket A', StudentImport::paket('SD'));
        $this->assertNull(StudentImport::paket('D'));
        $this->assertSame('Kelas 12', StudentImport::kelas('Paket C', 'XII'));
        $this->assertSame('Kelas 7', StudentImport::kelas('Paket B', 'kelas 7'));
        $this->assertNull(StudentImport::kelas('Paket B', '10'));
    }
}
