<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\Attendance;
use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\Schedule;
use App\Models\Student;
use App\Models\Submission;
use App\Models\User;
use App\Support\AttendanceRecap;
use App\Support\H5pPackage;
use App\Support\LearningProgress;
use App\Support\Semester;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;

/**
 * Endpoint mode tutor di app: kelola materi & tugas, nilai tugas, absen, pengumuman.
 * Tutor hanya bisa mengakses mapel yang diampu (courses.tutor_id), admin semua mapel.
 */
class TutorController extends Controller
{
    private const MATERIAL_FILE = ['file', 'max:51200', 'mimes:pdf,jpg,jpeg,png,doc,docx,ppt,pptx,xls,xlsx'];

    public static function present(User $u): array
    {
        return [
            'id' => $u->id,
            'role' => $u->role === 'admin' ? 'admin' : 'tutor',
            'name' => $u->name,
            'username' => $u->username ?? '',
            'email' => $u->email ?? '',
        ];
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user->isStaff(), 403, 'Khusus akun tutor.');

        return $user;
    }

    private function course(Request $request, int $id): Course
    {
        return $this->user($request)->manageableCourses()->findOrFail($id);
    }

    private static function fileUrl(?string $path): ?string
    {
        return $path ? Storage::disk('public')->url($path) : null;
    }

    public function me(Request $request)
    {
        return ['data' => self::present($this->user($request))];
    }

    public function courses(Request $request)
    {
        $courses = $this->user($request)->manageableCourses()
            ->withCount(['materials', 'assignments'])->orderBy('paket')->orderBy('kelas')->orderBy('name')->get();
        $ungraded = Submission::whereNull('score')
            ->join('assignments', 'assignments.id', '=', 'submissions.assignment_id')
            ->whereIn('assignments.course_id', $courses->pluck('id'))
            ->selectRaw('assignments.course_id, count(*) as n')->groupBy('assignments.course_id')->pluck('n', 'course_id');
        $students = $this->studentCounts($courses);

        return ['data' => $courses->map(fn (Course $c) => [
            'id' => $c->id,
            'name' => $c->name,
            'paket' => $c->paket,
            'kelas' => $c->kelas,
            'group' => "{$c->paket} · {$c->kelas}",
            'tutor' => $c->tutor,
            'description' => $c->description,
            'icon' => $c->icon,
            'color' => $c->color,
            'finished' => $c->finished,
            'total_siswa' => $students["{$c->paket}|{$c->kelas}"] ?? 0,
            'total_materi' => $c->materials_count,
            'total_tugas' => $c->assignments_count,
            'belum_dinilai' => (int) ($ungraded[$c->id] ?? 0),
        ])];
    }

    /** Jumlah warga belajar aktif per "paket|kelas". */
    private function studentCounts(Collection $courses): Collection
    {
        return Student::where('active', true)->whereIn('paket', $courses->pluck('paket')->unique())
            ->selectRaw('paket, kelas, count(*) as n')->groupBy('paket', 'kelas')->get()
            ->mapWithKeys(fn ($r) => ["{$r->paket}|{$r->kelas}" => (int) $r->n]);
    }

    public function students(Request $request, int $course)
    {
        $c = $this->course($request, $course);
        $total = $c->materials()->count();
        // Sekalian progres materi tiap warga belajar supaya tutor bisa lihat siapa yang tertinggal.
        $items = LearningProgress::forCourse($c)->map(fn (array $r) => [
            'id' => $r['student']->id,
            'name' => $r['student']->user->name,
            'nisn' => $r['student']->nisn,
            'phone' => $r['student']->phone ?? '',
            'materials_done' => $r['count'],
            'materials_total' => $total,
            'progress' => $r['percent'],
            'last_done_at' => $r['last'] ? Carbon::parse($r['last'])->toIso8601String() : null,
        ]);

        return ['data' => $items];
    }

    // ---------------------------------------------------------------- Materi

    private static function presentMaterial(LearningMaterial $m): array
    {
        return [
            'id' => $m->id,
            'course_id' => $m->course_id,
            'title' => $m->title,
            'type' => $m->type,
            'meta' => $m->meta(),
            'description' => $m->description ?? '',
            'sort' => $m->sort,
            'url' => $m->url,
            'duration_minutes' => $m->duration_minutes,
            'attachment_name' => $m->file_name,
            'attachment_size' => $m->file_size ? format_bytes($m->file_size) : null,
            'file_url' => self::fileUrl($m->file_path),
            'h5p_url' => $m->hasH5p() ? route('h5p.player', $m) : null,
            'questions' => $m->type === 'quiz' ? $m->questions()->count() : null,
            'done_count' => $m->completions_count ?? 0,
        ];
    }

    public function materials(Request $request, int $course)
    {
        $items = $this->course($request, $course)->materials()->withCount('completions')->get()
            ->map(fn (LearningMaterial $m) => self::presentMaterial($m));

        return ['data' => $items];
    }

    /**
     * Body multipart: title, type (pdf/video/h5p), description, sort, url + duration_minutes (video),
     * file (pdf/dokumen), h5p (paket .h5p). Kuis dibuat lewat panel admin karena ada soal-soalnya.
     */
    private function validateMaterial(Request $request, ?LearningMaterial $existing = null): array
    {
        $type = $request->input('type', $existing?->type);
        $data = $request->validate([
            'title' => [$existing ? 'sometimes' : 'required', 'string', 'max:255'],
            'type' => [$existing ? 'sometimes' : 'required', Rule::in($existing?->type === 'quiz' ? ['quiz'] : ['pdf', 'video', 'h5p'])],
            'description' => ['nullable', 'string', 'max:5000'],
            'sort' => ['nullable', 'integer', 'min:0'],
            'url' => [$type === 'video' && ! $existing?->url ? 'required' : 'nullable', 'url', 'max:500'],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'file' => ['nullable', ...self::MATERIAL_FILE],
            'h5p' => [$type === 'h5p' && ! $existing?->h5p_file ? 'required' : 'nullable', 'file', 'max:65536', 'extensions:h5p,zip',
                function (string $attr, $value, \Closure $fail) {
                    try {
                        H5pPackage::inspect($value->getRealPath());
                    } catch (\RuntimeException $e) {
                        $fail($e->getMessage());
                    }
                }],
        ], ['h5p.required' => 'Pilih file .h5p untuk materi interaktif.', 'url.required' => 'Isi link video.']);

        $fields = collect($data)->only(['title', 'type', 'description', 'url', 'duration_minutes'])->all();
        if (array_key_exists('sort', $data)) {
            $fields['sort'] = $data['sort'] ?? 0;
        }
        if ($request->hasFile('file')) {
            $fields += $this->storePublic($request->file('file'), 'materials');
        }
        if ($request->hasFile('h5p')) {
            $fields['h5p_file'] = $request->file('h5p')->store('h5p-files', 'local');
        }

        return $fields;
    }

    private function storePublic(UploadedFile $file, string $dir): array
    {
        return ['file_path' => $file->store($dir, 'public'), 'file_name' => $file->getClientOriginalName()];
    }

    public function storeMaterial(Request $request, int $course)
    {
        $c = $this->course($request, $course);
        $fields = $this->validateMaterial($request);
        $fields['sort'] ??= (int) $c->materials()->max('sort') + 1;
        $m = $c->materials()->create($fields);

        return response()->json(['data' => self::presentMaterial($m->fresh())], 201);
    }

    private function material(Request $request, int $id): LearningMaterial
    {
        $m = LearningMaterial::findOrFail($id);
        $this->course($request, $m->course_id);

        return $m;
    }

    public function updateMaterial(Request $request, int $material)
    {
        $m = $this->material($request, $material);
        $m->update($this->validateMaterial($request, $m));

        return ['data' => self::presentMaterial($m->fresh())];
    }

    public function destroyMaterial(Request $request, int $material)
    {
        $this->material($request, $material)->delete();

        return ['data' => ['message' => 'Materi dihapus.']];
    }

    // ---------------------------------------------------------------- Tugas

    private static function presentAssignment(Assignment $a, int $students = 0): array
    {
        return [
            'id' => $a->id,
            'course_id' => $a->course_id,
            'course_name' => $a->course->name,
            'title' => $a->title,
            'instruction' => $a->instruction ?? '',
            'deadline' => $a->deadline->toIso8601String(),
            'attachment_name' => $a->file_name,
            'attachment_size' => $a->file_size ? format_bytes($a->file_size) : null,
            'attachment_url' => self::fileUrl($a->file_path),
            'total_siswa' => $students,
            'dikumpulkan' => $a->submissions_count ?? 0,
            'belum_dinilai' => $a->ungraded_count ?? 0,
        ];
    }

    public function assignments(Request $request, int $course)
    {
        $c = $this->course($request, $course);
        $students = $c->students()->count();
        $items = $c->assignments()->with('course:id,name')
            ->withCount(['submissions', 'submissions as ungraded_count' => fn ($q) => $q->whereNull('score')])
            ->orderByDesc('deadline')->get()
            ->map(fn (Assignment $a) => self::presentAssignment($a, $students));

        return ['data' => $items];
    }

    private function validateAssignment(Request $request, bool $creating): array
    {
        $data = $request->validate([
            'title' => [$creating ? 'required' : 'sometimes', 'string', 'max:255'],
            'instruction' => ['nullable', 'string', 'max:5000'],
            'deadline' => [$creating ? 'required' : 'sometimes', 'date'],
            'file' => ['nullable', ...self::MATERIAL_FILE],
        ]);
        $fields = collect($data)->only(['title', 'instruction', 'deadline'])->all();
        if ($request->hasFile('file')) {
            $fields += $this->storePublic($request->file('file'), 'assignments');
        }

        return $fields;
    }

    public function storeAssignment(Request $request, int $course)
    {
        $c = $this->course($request, $course);
        $a = $c->assignments()->create($this->validateAssignment($request, true));

        return response()->json(['data' => self::presentAssignment($a->load('course'), $c->students()->count())], 201);
    }

    private function assignment(Request $request, int $id): Assignment
    {
        $a = Assignment::with('course')->findOrFail($id);
        $this->course($request, $a->course_id);

        return $a;
    }

    public function updateAssignment(Request $request, int $assignment)
    {
        $a = $this->assignment($request, $assignment);
        $a->update($this->validateAssignment($request, false));

        return ['data' => self::presentAssignment($a->loadCount([
            'submissions', 'submissions as ungraded_count' => fn ($q) => $q->whereNull('score'),
        ]), $a->course->students()->count())];
    }

    public function destroyAssignment(Request $request, int $assignment)
    {
        $a = $this->assignment($request, $assignment);
        foreach ($a->submissions as $sub) {
            Storage::disk('local')->delete($sub->file_path);
        }
        $a->delete();

        return ['data' => ['message' => 'Tugas dihapus.']];
    }

    /** Semua warga belajar di kelas mapel ini, beserta kiriman tugasnya (kalau ada). */
    public function submissions(Request $request, int $assignment)
    {
        $a = $this->assignment($request, $assignment);
        $subs = $a->submissions()->get()->keyBy('student_id');

        $items = $a->course->students()->with('user:id,name')->get()
            ->sortBy('user.name')
            // yang sudah kirim tapi belum dinilai paling atas
            ->sortBy(fn (Student $s) => match (true) {
                ! $subs->has($s->id) => 2,
                $subs[$s->id]->score === null => 0,
                default => 1,
            })->values()
            ->map(function (Student $s) use ($subs, $a) {
                $sub = $subs->get($s->id);

                return [
                    'student_id' => $s->id,
                    'name' => $s->user->name,
                    'nisn' => $s->nisn,
                    'submission' => $sub ? [
                        'id' => $sub->id,
                        'file_name' => $sub->file_name,
                        'file_size' => format_bytes($sub->file_size),
                        'file_url' => url(URL::temporarySignedRoute('api.submission.file', now()->addHour(),
                            ['submission' => $sub->id], absolute: false)),
                        'submitted_at' => $sub->updated_at->toIso8601String(),
                        'late' => $sub->updated_at->greaterThan($a->deadline),
                        'score' => $sub->score,
                        'feedback' => $sub->feedback,
                    ] : null,
                ];
            });

        return ['data' => $items];
    }

    /** Link unduh file kiriman untuk dibuka di browser HP (tanpa header token), berlaku 1 jam. */
    public function submissionFile(Submission $submission)
    {
        return Storage::disk('local')->download(
            $submission->file_path,
            "{$submission->student->nisn}_{$submission->file_name}",
        );
    }

    public function grade(Request $request, int $submission)
    {
        $sub = Submission::with('assignment')->findOrFail($submission);
        $this->course($request, $sub->assignment->course_id);
        $data = $request->validate([
            'score' => ['required', 'integer', 'min:0', 'max:100'],
            'feedback' => ['nullable', 'string', 'max:2000'],
        ]);
        $sub->update([...$data, 'graded_at' => now()]);

        return ['data' => ['id' => $sub->id, 'score' => $sub->score, 'feedback' => $sub->feedback]];
    }

    // ---------------------------------------------------------------- Jadwal & absen

    public function schedules(Request $request)
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $courses = $this->user($request)->manageableCourses()->get(['id', 'paket', 'kelas']);
        $students = $this->studentCounts($courses);

        $items = Schedule::whereIn('course_id', $courses->pluck('id'))
            ->whereBetween('date', [
                $request->date('from') ?? now()->subMonths(1)->startOfMonth(),
                $request->date('to') ?? now()->addMonths(2)->endOfMonth(),
            ])
            ->with('course:id,name,paket,kelas,tutor')
            ->withCount(['attendances', 'attendances as hadir_count' => fn ($q) => $q->where('status', 'hadir')])
            ->orderBy('date')->orderBy('start_time')->get()
            ->map(fn (Schedule $s) => [
                ...self::presentSchedule($s),
                'total_siswa' => $students["{$s->course->paket}|{$s->course->kelas}"] ?? 0,
                'tercatat' => $s->attendances_count,
                'hadir' => $s->hadir_count,
            ]);

        return ['data' => $items];
    }

    private static function presentSchedule(Schedule $s): array
    {
        return [
            'id' => $s->id,
            'course_id' => $s->course_id,
            'course_name' => $s->course->name,
            'group' => "{$s->course->paket} · {$s->course->kelas}",
            'date' => $s->date->toDateString(),
            'time' => substr($s->start_time, 0, 5).' - '.substr($s->end_time, 0, 5),
            'start_at' => $s->startsAt()->toIso8601String(),
            'end_at' => $s->endsAt()->toIso8601String(),
            'tutor' => $s->tutor ?? $s->course->tutor ?? '-',
            'room' => $s->room ?? '-',
            'meeting_url' => $s->meeting_url,
            'track_attendance' => $s->track_attendance,
        ];
    }

    private function schedule(Request $request, int $id): Schedule
    {
        $s = Schedule::with('course')->findOrFail($id);
        $this->course($request, $s->course_id);

        return $s;
    }

    /** Daftar absen satu jadwal: semua warga belajar di kelasnya dengan statusnya. */
    public function attendance(Request $request, int $schedule)
    {
        $s = $this->schedule($request, $schedule);
        $atts = $s->attendances()->get()->keyBy('student_id');
        $now = now();

        $rows = $s->course->students()->with('user:id,name')->get()->sortBy('user.name')->values()
            ->map(function (Student $st) use ($atts, $s, $now) {
                $att = $atts->get($st->id);

                return [
                    'student_id' => $st->id,
                    'name' => $st->user->name,
                    'nisn' => $st->nisn,
                    'status' => $s->statusFor($att, $now),
                    'note' => $att?->note,
                    'source' => $att?->source,
                    'checked_in_at' => $att?->checked_in_at?->toIso8601String(),
                    'face_score' => $att?->face_score, // kemiripan selfie (absen sendiri), null = tanpa selfie
                ];
            });

        return ['data' => [...self::presentSchedule($s), 'students' => $rows]];
    }

    /** Rekap absen semua warga belajar di satu mapel dalam satu semester. Query: semester=2026-1. */
    public function attendanceRecap(Request $request, int $course)
    {
        $c = $this->course($request, $course);
        $semester = Semester::fromKey($request->query('semester'));
        $recap = AttendanceRecap::build($semester, collect([$c]))->first();

        return ['data' => [
            'semester' => $semester->toArray(),
            'semesters' => StudentController::semesterOptions(),
            'course_id' => $c->id,
            'course_name' => $c->name,
            'group' => "{$c->paket} · {$c->kelas}",
            'meetings' => $recap['meetings'],
            'students' => $recap['students']->map(fn (array $r) => [
                'student_id' => $r['student']->id,
                'name' => $r['student']->user->name,
                'nisn' => $r['student']->nisn,
                ...collect($r)->except('student')->all(),
            ]),
        ]];
    }

    /** Body: statuses[<student_id>] = hadir/izin/sakit/alpa, notes[<student_id>] opsional. */
    public function saveAttendance(Request $request, int $schedule)
    {
        $s = $this->schedule($request, $schedule);
        $data = $request->validate([
            'statuses' => ['required', 'array'],
            'statuses.*' => ['required', Rule::in(array_keys(Attendance::STATUSES))],
            'notes' => ['nullable', 'array'],
            'notes.*' => ['nullable', 'string', 'max:500'],
        ]);
        $allowed = $s->course->students()->pluck('id')->flip();

        foreach ($data['statuses'] as $studentId => $status) {
            if (! $allowed->has((int) $studentId)) {
                continue;
            }
            $att = Attendance::firstOrNew(['schedule_id' => $s->id, 'student_id' => (int) $studentId]);
            $note = $data['notes'][$studentId] ?? null;
            if ($att->exists && $att->status === $status && $note === null) {
                continue; // tidak berubah, biarkan catatan asli dari siswa
            }
            $att->fill([
                'status' => $status,
                'note' => $note ?? $att->note,
                'checked_in_at' => $att->checked_in_at ?? now(),
                'source' => 'tutor',
            ])->save();
        }

        return $this->attendance($request, $schedule);
    }

    // ---------------------------------------------------------------- Pengumuman

    public function announcements(Request $request)
    {
        $user = $this->user($request);
        $items = Announcement::query()
            ->when($user->role !== 'admin', fn ($q) => $q->where('user_id', $user->id))
            ->with('author:id,name')->latest('published_at')->latest('id')->limit(100)->get()
            ->map(fn (Announcement $a) => [
                'id' => $a->id,
                'title' => $a->title,
                'body' => $a->body,
                'target' => $a->paket ? trim("{$a->paket} {$a->kelas}") : 'Semua warga belajar',
                'author' => $a->author?->name ?? 'Admin',
                'date' => ($a->published_at ?? $a->created_at)->toIso8601String(),
                'can_delete' => $user->role === 'admin' || $a->user_id === $user->id,
            ]);

        return ['data' => $items];
    }

    /** Tutor wajib pilih mapel (dikirim ke kelas mapel itu), admin boleh kosong = semua warga belajar. */
    public function storeAnnouncement(Request $request)
    {
        $user = $this->user($request);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:5000'],
            'course_id' => [$user->role === 'admin' ? 'nullable' : 'required', 'integer'],
        ], ['course_id.required' => 'Pilih kelas tujuan.']);
        $course = isset($data['course_id']) ? $this->course($request, $data['course_id']) : null;

        $a = Announcement::create([
            'title' => $data['title'],
            'body' => $data['body'],
            'paket' => $course?->paket,
            'kelas' => $course?->kelas,
            'user_id' => $user->id,
            'published_at' => now(),
        ]);

        return response()->json(['data' => ['id' => $a->id]], 201);
    }

    public function destroyAnnouncement(Request $request, int $announcement)
    {
        $user = $this->user($request);
        $a = Announcement::findOrFail($announcement);
        abort_unless($user->role === 'admin' || $a->user_id === $user->id, 403, 'Hanya bisa menghapus pengumuman sendiri.');
        $a->delete();

        return ['data' => ['message' => 'Pengumuman dihapus.']];
    }
}
