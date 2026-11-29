<?php

namespace Tests\Feature;

use App\Filament\Resources\LearningMaterials\Pages\CreateLearningMaterial;
use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\User;
use App\Support\H5pPackage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class H5pTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURE = __DIR__.'/../fixtures/benar-salah.h5p';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('public');
        Storage::fake('local');
    }

    private function material(string $type = 'h5p'): LearningMaterial
    {
        Storage::disk('local')->put('h5p-files/benar-salah.h5p', file_get_contents(self::FIXTURE));

        return LearningMaterial::create([
            'course_id' => Course::where('name', 'Matematika')->first()->id,
            'title' => 'Benar atau salah', 'type' => $type, 'h5p_file' => 'h5p-files/benar-salah.h5p',
        ]);
    }

    private function token(): string
    {
        return $this->postJson('/api/login', ['username' => '1234567890', 'password' => 'siswa123'])->json('token');
    }

    public function test_package_is_extracted_and_player_page_works(): void
    {
        $m = $this->material();

        $this->assertSame('H5P.TrueFalse', $m->h5p_main);
        Storage::disk('public')->assertExists("{$m->h5p_dir}/h5p.json");
        Storage::disk('public')->assertExists("{$m->h5p_dir}/content/content.json");
        Storage::disk('public')->assertExists("{$m->h5p_dir}/H5P.TrueFalse-1.6/library.json");

        $this->get("/h5p/{$m->id}")->assertOk()->assertSee("/storage/{$m->h5p_dir}", false)
            ->assertSee('/vendor/h5p-standalone/main.bundle.js', false);
        $this->assertSame('Interaktif', $m->meta());
    }

    public function test_material_without_h5p_has_no_player(): void
    {
        $pdf = LearningMaterial::where('type', 'pdf')->first();
        $this->get("/h5p/{$pdf->id}")->assertNotFound();
    }

    public function test_api_lists_player_url_and_keeps_best_score(): void
    {
        $m = $this->material('video');
        $token = $this->token();

        $item = collect($this->withToken($token)->getJson("/api/courses/{$m->course_id}/materials")->json('data'))
            ->firstWhere('id', $m->id);
        $this->assertStringEndsWith("/h5p/{$m->id}", $item['h5p_url']);
        $this->assertStringEndsWith('Interaktif', $item['meta']);

        $this->withToken($token)->postJson("/api/materials/{$m->id}/h5p-result", ['score' => 1, 'max' => 2])
            ->assertOk()->assertJsonPath('data.score', 50);
        $this->withToken($token)->postJson("/api/materials/{$m->id}/h5p-result", ['score' => 2, 'max' => 2])
            ->assertJsonPath('data.best', 100);
        $this->withToken($token)->postJson("/api/materials/{$m->id}/h5p-result", ['score' => 0, 'max' => 2])
            ->assertJsonPath('data.score', 0)->assertJsonPath('data.best', 100);

        $this->assertDatabaseHas('grades', ['source_id' => $m->id, 'category' => 'Kuis', 'score' => 100]);
        $this->assertDatabaseHas('material_completions', ['learning_material_id' => $m->id]);
    }

    public function test_replacing_or_deleting_cleans_old_files(): void
    {
        $m = $this->material();
        $oldDir = $m->h5p_dir;

        Storage::disk('local')->put('h5p-files/baru.h5p', file_get_contents(self::FIXTURE));
        $m->update(['h5p_file' => 'h5p-files/baru.h5p']);
        Storage::disk('public')->assertMissing("$oldDir/h5p.json");
        Storage::disk('local')->assertMissing('h5p-files/benar-salah.h5p');

        $dir = $m->h5p_dir;
        $m->delete();
        Storage::disk('public')->assertMissing("$dir/h5p.json");
        Storage::disk('local')->assertMissing('h5p-files/baru.h5p');
    }

    public function test_unsafe_entries_are_skipped(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'h5p');
        copy(self::FIXTURE, $path);
        $zip = new ZipArchive;
        $zip->open($path);
        $zip->addFromString('content/shell.php', '<?php echo 1;');
        $zip->addFromString('content/.htaccess', 'Options +ExecCGI');
        $zip->addFromString('../keluar.js', 'alert(1)');
        $zip->addFromString('content/page.html', '<script>alert(1)</script>');
        $zip->close();

        $info = H5pPackage::extract($path);
        $files = Storage::disk('public')->allFiles($info['dir']);

        $this->assertNotEmpty($files);
        foreach ($files as $f) {
            $this->assertDoesNotMatchRegularExpression('/\.(php|html|htaccess)$/', $f);
        }
        Storage::disk('public')->assertMissing('keluar.js');
        Storage::disk('public')->assertMissing('h5p/keluar.js');
        unlink($path);
    }

    public function test_invalid_package_is_rejected(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'h5p');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('readme.txt', 'bukan h5p');
        $zip->close();

        $this->expectException(RuntimeException::class);
        H5pPackage::inspect($path);
    }

    public function test_admin_uploads_h5p_material(): void
    {
        $this->actingAs(User::where('username', 'admin')->first());

        Livewire::test(CreateLearningMaterial::class)
            ->fillForm([
                'course_id' => Course::first()->id, 'type' => 'h5p', 'title' => 'Latihan interaktif',
                'h5p_file' => UploadedFile::fake()->createWithContent('latihan.h5p', file_get_contents(self::FIXTURE)),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $m = LearningMaterial::where('title', 'Latihan interaktif')->first();
        $this->assertSame('H5P.TrueFalse', $m->h5p_main);
        Storage::disk('public')->assertExists("{$m->h5p_dir}/h5p.json");
    }

    public function test_admin_upload_rejects_non_h5p_zip(): void
    {
        $this->actingAs(User::where('username', 'admin')->first());
        $path = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('readme.txt', 'bukan h5p');
        $zip->close();

        Livewire::test(CreateLearningMaterial::class)
            ->fillForm([
                'course_id' => Course::first()->id, 'type' => 'h5p', 'title' => 'Salah file',
                'h5p_file' => UploadedFile::fake()->createWithContent('salah.h5p', file_get_contents($path)),
            ])
            ->call('create')
            ->assertHasFormErrors(['h5p_file']);
        unlink($path);
    }
}
