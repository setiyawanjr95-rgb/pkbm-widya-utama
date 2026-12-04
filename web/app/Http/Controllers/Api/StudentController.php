<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\Attendance;
use App\Models\Course;
use App\Models\Exam;
use App\Models\Grade;
use App\Models\LearningMaterial;
use App\Models\Schedule;
use App\Models\Student;
use App\Models\Submission;
use App\Support\AttendanceRecap;
use App\Support\FaceVerifier;
use App\Support\LearningProgress;
use App\Support\ReportCard;
use App\Support\Semester;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Semua endpoint data untuk app Android warga belajar. Response selalu dibungkus "data". */
class StudentController extends Controller
{
    public static function present(Student $s): array
    {
        return [
            'id' => $s->id,
            'role' => 'student',
            'name' => $s->user->name,
            'username' => $s->user->username,
            'nisn' => $s->nisn,
            'paket' => $s->paket,
            'kelas' => $s->kelas,
            'email' => $s->user->email ?? '',
            'phone' => $s->phone ?? '',
            'address' => $s->address ?? '',
            // none / pending / approved / rejected: absen hadir butuh approved
            'face_status' => $s->face_status ?? 'none',
            'face_note' => $s->face_note,
        ];
    }

    private function student(Request $request): Student
    {
        return $request->user()->student ?? abort(403, 'Khusus akun warga belajar.');
    }

    private function course(Request $request, int $id): Course
    {
        return $this->student($request)->courses()->findOrFail($id);
    }

    private static function fileUrl(?string $path): ?string
    {
        return $path ? Storage::disk('public')->url($path) : null;
    }

    public function me(Request $request)
    {
        return ['data' => self::present($this->student($request))];
    }

    /** Daftar wajah: selfie acuan + persetujuan. Status jadi pending sampai disetujui admin. */
    public function enrollFace(Request $request, FaceVerifier $faces)
    {
        $student = $this->student($request);
        $request->validate([
            'photo' => ['required', 'file', 'max:8192', 'mimes:jpg,jpeg,png,webp'],
            'consent' => ['accepted'],
        ], [
            'photo.required' => 'Ambil selfie dulu.',
            'consent.accepted' => 'Centang persetujuan penggunaan data wajah dulu.',
        ]);
        abort_if($student->face_status === 'approved', 422, 'Wajah kamu sudah terverifikasi. Hubungi admin kalau mau ganti foto.');

        $embedding = $faces->embed($request->file('photo'));
        if ($student->face_photo_path) {
            Storage::disk('local')->delete($student->face_photo_path);
        }
        $student->update([
            'face_status' => 'pending',
            'face_photo_path' => $request->file('photo')->store('faces', 'local'),
            'face_embedding' => $embedding,
            'face_consent_at' => now(),
            'face_reviewed_at' => null,
            'face_note' => null,
        ]);

        return ['data' => self::present($student->fresh('user'))];
    }

    public function updateProfile(Request $request)
    {
        $student = $this->student($request);
        $data = $request->validate([
            'email' => ['nullable', 'email', 'unique:users,email,'.$student->user_id],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:500'],
        ]);
        $student->user->update(['email' => $data['email'] ?? $student->user->email]);
        $student->update(collect($data)->only(['phone', 'address'])->all());

        return ['data' => self::present($student->fresh('user'))];
    }

    public function courses(Request $request)
    {
        $student = $this->student($request);
        $done = $student->completedMaterials()->pluck('learning_materials.id');

        $courses = $student->courses()->withCount(['materials', 'assignments'])
            ->with('materials:id,course_id')->orderBy('name')->get()
            ->map(fn (Course $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'paket' => "{$c->paket} · {$c->kelas}",
                'tutor' => $c->tutor,
                'description' => $c->description,
                'total_materi' => $c->materials_count,
                'total_tugas' => $c->assignments_count,
                'progress' => $c->materials_count
                    ? round($c->materials->pluck('id')->intersect($done)->count() / $c->materials_count, 2) : 0,
                'finished' => $c->finished,
                'icon' => $c->icon,
                'color' => $c->color,
            ]);

        return ['data' => $courses];
    }

    public function materials(Request $request, int $course)
    {
        $student = $this->student($request);
        $done = $student->completedMaterials()->pluck('learning_materials.id');

        $c = $this->course($request, $course);
        $materials = $c->materials()->withCount('questions')->get();
        $locks = LearningProgress::locks($c, $materials, $done);
        $materials = $materials
            ->map(fn (LearningMaterial $m) => [
                'id' => $m->id,
                'course_id' => $m->course_id,
                'title' => $m->title,
                'type' => $m->type,
                'meta' => $m->meta(),
                'description' => $m->description ?? '',
                'done' => $done->contains($m->id),
                'attachment_name' => $m->file_name,
                'attachment_size' => $m->file_size ? format_bytes($m->file_size) : null,
                'url' => $m->type === 'video' && $m->url ? $m->url : self::fileUrl($m->file_path),
                'h5p_url' => $m->hasH5p() ? route('h5p.player', $m) : null,
                // Mapel berurutan: terkunci sampai materi sebelumnya selesai.
                'locked' => isset($locks[$m->id]),
                'lock_reason' => isset($locks[$m->id]) ? "Selesaikan dulu: {$locks[$m->id]}" : null,
                // Kuis/H5P selesai kalau nilainya >= min_score; PDF/video lewat tombol Tandai selesai.
                'min_score' => $m->completesByScore() ? $m->min_score : null,
            ]);

        return ['data' => $materials];
    }

    private function material(Request $request, int $id): LearningMaterial
    {
        $material = LearningMaterial::findOrFail($id);
        $this->course($request, $material->course_id);
        $blocker = LearningProgress::blockerFor($this->student($request), $material);
        abort_if($blocker !== null, 423, "Materi ini masih terkunci. Selesaikan dulu: {$blocker}");

        return $material;
    }

    /** "Tandai selesai" untuk PDF/video. Kuis & H5P selesai otomatis kalau nilainya cukup. */
    public function completeMaterial(Request $request, int $material)
    {
        $m = $this->material($request, $material);
        abort_if($m->completesByScore(), 422, $m->min_score
            ? "Kerjakan dulu, materi ini selesai kalau nilainya minimal {$m->min_score}."
            : 'Kerjakan dulu, materi ini selesai setelah dikerjakan.');
        $this->student($request)->completedMaterials()->syncWithoutDetaching([$m->id]);

        return ['data' => ['done' => true]];
    }

    public function quiz(Request $request, int $material)
    {
        $m = $this->material($request, $material);
        abort_unless($m->type === 'quiz', 404);

        return ['data' => [
            'id' => $m->id,
            'title' => $m->title,
            'questions' => $m->questions->map(fn ($q) => [
                'id' => $q->id, 'question' => $q->question, 'options' => $q->options,
            ]),
        ]];
    }

    /** Body: answers[<question_id>] = index opsi. Nilai kuis disimpan ke rekap nilai. */
    public function submitQuiz(Request $request, int $material)
    {
        $m = $this->material($request, $material);
        abort_unless($m->type === 'quiz', 404);
        $answers = $request->validate(['answers' => ['required', 'array']])['answers'];

        $questions = $m->questions;
        $correct = $questions->filter(fn ($q) => isset($answers[$q->id]) && (int) $answers[$q->id] === $q->answer)->count();
        $score = $questions->count() ? (int) round($correct / $questions->count() * 100) : 0;

        $student = $this->student($request);
        Grade::updateOrCreate(
            ['student_id' => $student->id, 'source_type' => LearningMaterial::class, 'source_id' => $m->id],
            ['course_id' => $m->course_id, 'category' => 'Kuis', 'title' => $m->title, 'score' => $score],
        );
        $passed = $m->passes($score);
        if ($passed) {
            $student->completedMaterials()->syncWithoutDetaching([$m->id]);
        }

        return ['data' => [
            'score' => $score,
            'passed' => $passed,
            'min_score' => $m->min_score,
            'correct' => $correct,
            'total' => $questions->count(),
            'answers' => $questions->mapWithKeys(fn ($q) => [$q->id => $q->answer]),
        ]];
    }

    /**
     * Skor akhir konten H5P dari app (event xAPI completed/answered). Disimpan sebagai nilai Kuis,
     * nilai tertinggi yang dipakai kalau dikerjakan berulang. Catatan: skor dihitung di perangkat.
     */
    public function submitH5pResult(Request $request, int $material)
    {
        $m = $this->material($request, $material);
        abort_unless($m->hasH5p(), 404);
        $data = $request->validate([
            'score' => ['required', 'numeric', 'min:0'],
            'max' => ['required', 'numeric', 'gt:0'],
        ]);
        $score = (int) round(min($data['score'], $data['max']) / $data['max'] * 100);

        $student = $this->student($request);
        $grade = Grade::firstOrNew(['student_id' => $student->id, 'source_type' => LearningMaterial::class, 'source_id' => $m->id]);
        if (! $grade->exists || $score > $grade->score) {
            $grade->fill(['course_id' => $m->course_id, 'category' => 'Kuis', 'title' => $m->title, 'score' => $score])->save();
        }
        $passed = $m->type !== 'h5p' || $m->passes($grade->score);
        if ($passed) {
            $student->completedMaterials()->syncWithoutDetaching([$m->id]);
        }

        return ['data' => ['score' => $score, 'best' => $grade->score, 'passed' => $passed, 'min_score' => $m->min_score]];
    }

    public function assignments(Request $request)
    {
        $student = $this->student($request);
        $submissions = $student->submissions()->get()->keyBy('assignment_id');

        $assignments = Assignment::whereIn('course_id', $student->courses()->select('id'))
            ->with('course:id,name')->orderByDesc('deadline')->get()
            ->map(function (Assignment $a) use ($submissions) {
                $sub = $submissions->get($a->id);

                return [
                    'id' => $a->id,
                    'course_id' => $a->course_id,
                    'course_name' => $a->course->name,
                    'title' => $a->title,
                    'deadline' => $a->deadline->toIso8601String(),
                    'instruction' => $a->instruction ?? '',
                    'attachment_name' => $a->file_name ?? '',
                    'attachment_size' => format_bytes($a->file_size),
                    'attachment_url' => self::fileUrl($a->file_path),
                    'status' => ! $sub ? 'belum' : ($sub->score === null ? 'dikumpulkan' : 'dinilai'),
                    'submitted_file' => $sub?->file_name,
                    'submitted_at' => $sub?->updated_at?->toIso8601String(),
                    'score' => $sub?->score,
                    'feedback' => $sub?->feedback,
                ];
            });

        return ['data' => $assignments];
    }

    public function submitAssignment(Request $request, int $assignment)
    {
        $student = $this->student($request);
        $a = Assignment::findOrFail($assignment);
        $this->course($request, $a->course_id);

        $file = $request->validate([
            'file' => ['required', 'file', 'max:20480', 'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx,ppt,pptx,zip'],
        ])['file'];

        $existing = Submission::where('assignment_id', $a->id)->where('student_id', $student->id)->first();
        abort_if($existing?->score !== null, 422, 'Tugas sudah dinilai, tidak bisa dikirim ulang.');
        if ($existing) {
            Storage::disk('local')->delete($existing->file_path);
        }

        $sub = Submission::updateOrCreate(
            ['assignment_id' => $a->id, 'student_id' => $student->id],
            [
                'file_path' => $file->store("submissions/{$a->id}", 'local'),
                'file_name' => $file->getClientOriginalName(),
                'file_size' => $file->getSize(),
            ],
        );

        return response()->json(['data' => ['id' => $sub->id, 'status' => 'dikumpulkan']], 201);
    }

    /** Rata-rata nilai per mapel per kategori, plus rinciannya. */
    public function grades(Request $request)
    {
        $grades = $this->student($request)->grades()->with('course:id,name,icon,color')->latest()->get()
            ->groupBy(fn (Grade $g) => $g->course_id.'|'.$g->category)
            ->map(function ($items) {
                $course = $items->first()->course;

                return [
                    'course_id' => $course->id,
                    'course_name' => $course->name,
                    'category' => $items->first()->category,
                    'score' => (int) round($items->avg('score')),
                    'icon' => $course->icon,
                    'color' => $course->color,
                    'items' => $items->map(fn (Grade $g) => [
                        'title' => $g->title, 'score' => $g->score, 'date' => $g->updated_at->toIso8601String(),
                    ])->values(),
                ];
            })->sortBy('course_name')->values();

        return ['data' => $grades];
    }

    public function schedules(Request $request)
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $student = $this->student($request);
        $now = now();

        $schedules = Schedule::whereIn('course_id', $student->courses()->select('id'))
            ->whereBetween('date', [
                $request->date('from') ?? now()->subMonths(1)->startOfMonth(),
                $request->date('to') ?? now()->addMonths(2)->endOfMonth(),
            ])
            ->with(['course:id,name,tutor', 'attendances' => fn ($q) => $q->where('student_id', $student->id)])
            ->orderBy('date')->orderBy('start_time')->get()
            ->map(fn (Schedule $s) => self::presentSchedule($s, $s->attendances->first(), $now));

        return ['data' => $schedules];
    }

    /** Rekap kehadiran sendiri per mapel dalam satu semester. Query: semester=2026-1 (kosong = semester berjalan). */
    public function attendanceRecap(Request $request)
    {
        $student = $this->student($request);
        $semester = Semester::fromKey($request->query('semester'));
        $courses = $student->courses()->orderBy('name')->get();

        $items = AttendanceRecap::build($semester, $courses, $student)->map(fn (array $r) => [
            'course_id' => $r['course']->id,
            'course_name' => $r['course']->name,
            'icon' => $r['course']->icon,
            'color' => $r['course']->color,
            ...collect($r['students']->first())->except('student')->all(),
        ]);

        return ['data' => [
            'semester' => $semester->toArray(),
            'semesters' => self::semesterOptions(),
            'courses' => $items,
        ]];
    }

    /** Rapor sendiri: nilai akhir per mapel satu semester. Query: semester=2026-1 (kosong = semester berjalan). */
    public function reportCard(Request $request)
    {
        $card = ReportCard::forStudent(Semester::fromKey($request->query('semester')), $this->student($request));

        return ['data' => [
            'semester' => $card['semester']->toArray(),
            'semesters' => self::semesterOptions(),
            'courses' => $card['rows']->map(fn (array $r) => [
                'course_id' => $r['course']->id,
                'course_name' => $r['course']->name,
                'icon' => $r['course']->icon,
                'color' => $r['course']->color,
                'kkm' => $r['course']->kkm,
                'weights' => ['tugas' => $r['course']->weight_tugas, 'kuis' => $r['course']->weight_kuis, 'ujian' => $r['course']->weight_ujian],
                'tugas' => $r['tugas'],
                'kuis' => $r['kuis'],
                'ujian' => $r['ujian'],
                'final' => $r['final'],
                'predicate' => $r['predicate'],
                'predicate_label' => $r['predicate'] ? ReportCard::PREDICATES[$r['predicate']] : null,
            ])->values(),
            'average' => $card['average'],
            'attendance' => $card['attendance'],
            'note' => $card['note'],
        ]];
    }

    public static function semesterOptions(): array
    {
        return collect(Semester::options())->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values()->all();
    }

    private static function presentSchedule(Schedule $s, ?Attendance $att, $now): array
    {
        return [
            'id' => $s->id,
            'date' => $s->date->toDateString(),
            'course_name' => $s->course->name,
            'time' => substr($s->start_time, 0, 5).' - '.substr($s->end_time, 0, 5),
            'start_at' => $s->startsAt()->toIso8601String(),
            'end_at' => $s->endsAt()->toIso8601String(),
            'tutor' => $s->tutor ?? $s->course->tutor ?? '-',
            'room' => $s->room ?? '-',
            'meeting_url' => $s->meeting_url,
            'track_attendance' => $s->track_attendance,
            'face_required' => $s->track_attendance, // absen hadir wajib selfie cocok wajah
            // null = belum absen dan jadwal belum selesai; alpa = jadwal lewat tanpa absen
            'attendance_status' => $s->statusFor($att, $now),
            'checked_in_at' => $att?->checked_in_at?->toIso8601String(),
            'can_check_in' => $s->track_attendance && $att === null && $s->isCheckInOpen($now),
            'can_request_leave' => $s->track_attendance && $att === null && ! $s->hasEnded($now),
        ];
    }

    /** Absen sendiri: hadir (hanya saat jam absen dibuka) atau izin/sakit (sebelum jadwal selesai). */
    public function attend(Request $request, int $schedule, FaceVerifier $faces)
    {
        $student = $this->student($request);
        $s = Schedule::with('course:id,name,tutor')->findOrFail($schedule);
        $this->course($request, $s->course_id);
        abort_unless($s->track_attendance, 422, 'Jadwal ini tidak memakai absen.');

        $data = $request->validate([
            'status' => ['required', 'in:hadir,izin,sakit'],
            'note' => ['nullable', 'string', 'max:500', 'required_if:status,izin,sakit'],
            'proof' => ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,pdf'],
            'selfie' => ['nullable', 'file', 'max:8192', 'mimes:jpg,jpeg,png,webp'],
        ], ['note.required_if' => 'Tulis alasan izin/sakit.']);

        abort_if(Attendance::where('schedule_id', $s->id)->where('student_id', $student->id)->exists(),
            422, 'Kamu sudah absen untuk jadwal ini.');
        if ($data['status'] === 'hadir') {
            abort_unless($s->isCheckInOpen(), 422, $s->hasEnded()
                ? 'Jadwal sudah selesai, absen hadir ditutup.'
                : 'Absen hadir dibuka '.Schedule::CHECK_IN_EARLY_MINUTES.' menit sebelum jadwal mulai.');
            $score = $faces->verifyStudent($student, $request->file('selfie'), 'absen hadir', 'Sementara minta tutor mengisi absen kamu.');
        } else {
            abort_if($s->hasEnded(), 422, 'Jadwal sudah selesai. Hubungi admin untuk koreksi absen.');
        }

        $att = Attendance::create([
            'schedule_id' => $s->id,
            'student_id' => $student->id,
            'status' => $data['status'],
            'note' => $data['note'] ?? null,
            'proof_path' => $request->file('proof')?->store("attendances/{$s->id}", 'local'),
            'selfie_path' => $data['status'] === 'hadir' ? $request->file('selfie')->store("attendances/{$s->id}", 'local') : null,
            'face_score' => $score ?? null,
            'checked_in_at' => now(),
            'source' => 'app',
        ]);

        return response()->json(['data' => self::presentSchedule($s, $att, now())], 201);
    }

    public function announcements(Request $request)
    {
        $items = Announcement::visibleTo($this->student($request))->latest('published_at')->limit(50)->get()
            ->map(fn (Announcement $a) => [
                'id' => $a->id, 'title' => $a->title, 'body' => $a->body, 'date' => $a->published_at->toIso8601String(),
            ]);

        return ['data' => $items];
    }

    /**
     * Timeline tenggat: tugas (deadline) dan ujian (tutup) gabung jadi satu, urut waktu.
     * Termasuk yang lewat 14 hari terakhir supaya yang terlambat tetap kelihatan.
     * status: selesai, terlambat, akan_datang (ujian belum dibuka), menunggu.
     */
    public function timeline(Request $request)
    {
        $student = $this->student($request);
        $now = now();
        $from = $now->copy()->subDays(14);
        $courseIds = $student->courses()->select('id');
        $submitted = $student->submissions()->pluck('assignment_id')->flip();

        $tasks = Assignment::whereIn('course_id', $courseIds)->where('deadline', '>=', $from)
            ->with('course:id,name')->get()
            ->map(fn (Assignment $a) => [
                'type' => 'tugas',
                'id' => $a->id,
                'course_id' => $a->course_id,
                'course_name' => $a->course->name,
                'title' => $a->title,
                'starts_at' => null,
                'due_at' => $a->deadline->toIso8601String(),
                'status' => match (true) {
                    $submitted->has($a->id) => 'selesai',
                    $a->deadline->lt($now) => 'terlambat',
                    default => 'menunggu',
                },
            ]);

        $exams = Exam::where('published', true)->whereIn('course_id', $courseIds)->where('closes_at', '>=', $from)
            ->with(['course:id,name', 'attempts' => fn ($q) => $q->where('student_id', $student->id)])->get()
            ->map(fn (Exam $e) => [
                'type' => 'ujian',
                'id' => $e->id,
                'course_id' => $e->course_id,
                'course_name' => $e->course->name,
                'title' => $e->title,
                'starts_at' => $e->opens_at->toIso8601String(),
                'due_at' => $e->closes_at->toIso8601String(),
                'status' => match (true) {
                    $e->attempts->contains(fn ($a) => $a->submitted_at !== null) => 'selesai',
                    $e->closes_at->lt($now) => 'terlambat',
                    $e->opens_at->gt($now) => 'akan_datang',
                    default => 'menunggu',
                },
            ]);

        return ['data' => $tasks->concat($exams)->sortBy('due_at')->values()];
    }

    public function notifications(Request $request)
    {
        $items = $this->student($request)->notifications()->latest()->limit(100)->get()
            ->map(fn ($n) => [
                'id' => $n->id,
                'type' => $n->type,
                'title' => $n->title,
                'body' => $n->body,
                'time' => $n->created_at->locale('id')->diffForHumans(),
                'created_at' => $n->created_at->toIso8601String(),
                'read' => $n->read_at !== null,
            ]);

        return ['data' => $items];
    }

    public function readNotifications(Request $request)
    {
        $this->student($request)->notifications()->whereNull('read_at')->update(['read_at' => now()]);

        return ['data' => ['message' => 'OK']];
    }
}
