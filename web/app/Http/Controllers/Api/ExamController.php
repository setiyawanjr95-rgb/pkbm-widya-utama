<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamQuestion;
use App\Models\Student;
use App\Support\FaceVerifier;
use App\Support\LearningProgress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Ujian berwaktu (CBT) untuk app warga belajar. Waktu, nilai, dan urutan acak semuanya dipegang server;
 * kunci jawaban tidak pernah dikirim sebelum ujian ditutup (dan hanya kalau review diizinkan).
 */
class ExamController extends Controller
{
    private function student(Request $request): Student
    {
        return $request->user()->student ?? abort(403, 'Khusus akun warga belajar.');
    }

    private function exam(Request $request, int $id): Exam
    {
        $student = $this->student($request);

        return Exam::where('published', true)->whereIn('course_id', $student->courses()->select('id'))
            ->with(['course:id,name', 'questions'])->findOrFail($id);
    }

    private function attempt(Request $request, int $id): ExamAttempt
    {
        $attempt = ExamAttempt::where('student_id', $this->student($request)->id)
            ->with(['exam.course:id,name', 'exam.questions'])->findOrFail($id);
        // Lewat waktu tapi belum dikumpulkan: kumpulkan otomatis dulu.
        if (! $attempt->isFinished() && ! $attempt->acceptsAnswers()) {
            $attempt->finalize();
        }

        return $attempt;
    }

    public function index(Request $request)
    {
        $student = $this->student($request);
        ExamAttempt::finalizeExpired();

        $exams = Exam::where('published', true)->whereIn('course_id', $student->courses()->select('id'))
            ->with(['course:id,name', 'attempts' => fn ($q) => $q->where('student_id', $student->id)->latest('id')])
            ->withCount('questions')
            ->orderByDesc('opens_at')->get()
            ->map(fn (Exam $e) => $this->present($e, $student));

        return ['data' => $exams];
    }

    private function present(Exam $e, Student $student): array
    {
        $now = now();
        $remaining = $e->require_materials ? LearningProgress::remainingFor($student, $e) : 0;
        $attempts = $e->attempts;
        $ongoing = $attempts->first(fn (ExamAttempt $a) => ! $a->isFinished());
        $finished = $attempts->filter(fn (ExamAttempt $a) => $a->isFinished());
        $last = $finished->first();
        $scored = $finished->whereNotNull('score');

        return [
            'id' => $e->id,
            'course_id' => $e->course_id,
            'course_name' => $e->course->name,
            'title' => $e->title,
            'description' => $e->description ?? '',
            'opens_at' => $e->opens_at->toIso8601String(),
            'closes_at' => $e->closes_at->toIso8601String(),
            'duration_minutes' => $e->duration_minutes,
            'question_count' => $e->questions_count,
            'max_attempts' => $e->max_attempts,
            'attempts_used' => $attempts->count(),
            'require_face' => $e->require_face,
            // akan_datang, dibuka, dikerjakan, selesai, ditutup
            'status' => match (true) {
                $ongoing !== null => 'dikerjakan',
                $now->lt($e->opens_at) => 'akan_datang',
                $e->hasClosed($now) => $finished->isNotEmpty() ? 'selesai' : 'ditutup',
                $attempts->count() >= $e->max_attempts => 'selesai',
                default => 'dibuka',
            },
            'can_start' => $ongoing === null && $e->isOpen($now) && $attempts->count() < $e->max_attempts && $remaining === 0,
            // Syarat ujian: semua materi mapel harus selesai dulu.
            'materials_remaining' => $remaining,
            'ongoing_attempt_id' => $ongoing?->id,
            'last_attempt_id' => $last?->id,
            // Nilai: null kalau disembunyikan atau esai belum dinilai.
            'score' => $e->show_score ? $scored->max('score') : null,
            'waiting_grading' => $last !== null && $last->score === null,
            'can_review' => $last !== null && $e->review_after_close && $e->hasClosed($now),
        ];
    }

    /** Mulai ujian (atau lanjutkan yang sedang berjalan). Kalau require_face, wajib kirim selfie. */
    public function start(Request $request, int $exam, FaceVerifier $faces)
    {
        $student = $this->student($request);
        $e = $this->exam($request, $exam);

        $ongoing = ExamAttempt::where('exam_id', $e->id)->where('student_id', $student->id)->whereNull('submitted_at')->first();
        if ($ongoing) {
            return ['data' => $this->presentAttempt($this->attempt($request, $ongoing->id))];
        }

        abort_unless($e->isOpen(), 422, $e->hasClosed() ? 'Ujian sudah ditutup.'
            : 'Ujian dibuka '.$e->opens_at->translatedFormat('d M Y H:i').'.');
        abort_if($e->questions->isEmpty(), 422, 'Soal ujian belum tersedia.');
        if ($e->require_materials && ($left = LearningProgress::remainingFor($student, $e)) > 0) {
            abort(422, "Selesaikan dulu semua materi {$e->course->name} ({$left} materi lagi) sebelum mulai ujian.");
        }
        $request->validate(['selfie' => ['nullable', 'file', 'max:8192', 'mimes:jpg,jpeg,png,webp']]);
        $faceScore = $e->require_face
            ? $faces->verifyStudent($student, $request->file('selfie'), 'mulai ujian', 'Hubungi tutor.')
            : null;

        $attempt = DB::transaction(function () use ($e, $student, $faceScore) {
            // Kunci baris siswa supaya dua klik "Mulai" yang bersamaan tidak membuat dua percobaan.
            Student::whereKey($student->id)->lockForUpdate()->first();
            $used = ExamAttempt::where('exam_id', $e->id)->where('student_id', $student->id)->count();
            abort_if($used >= $e->max_attempts, 422, 'Jatah mengerjakan ujian ini sudah habis.');

            $now = now();
            $questions = $e->shuffle_questions ? $e->questions->shuffle() : $e->questions;

            return ExamAttempt::create([
                'exam_id' => $e->id,
                'student_id' => $student->id,
                'started_at' => $now,
                'deadline_at' => $now->copy()->addMinutes($e->duration_minutes)->min($e->closes_at),
                'layout' => [
                    'questions' => $questions->pluck('id')->all(),
                    'options' => $questions->where('type', 'pg')->mapWithKeys(function (ExamQuestion $q) use ($e) {
                        $order = array_keys($q->options ?? []);

                        return [$q->id => $e->shuffle_options ? collect($order)->shuffle()->all() : $order];
                    })->all(),
                ],
                'answers' => [],
                'face_score' => $faceScore,
            ]);
        });

        return response()->json(['data' => $this->presentAttempt($attempt->load('exam.questions'))], 201);
    }

    /** Lanjutkan pengerjaan (misalnya app sempat tertutup). */
    public function show(Request $request, int $attempt)
    {
        return ['data' => $this->presentAttempt($this->attempt($request, $attempt))];
    }

    /** Simpan jawaban (sebagian atau semua). Body: answers[<id soal>] = index pilihan / true|false / teks. */
    public function save(Request $request, int $attempt)
    {
        $a = $this->attempt($request, $attempt);
        abort_if($a->isFinished(), 422, 'Waktu habis, jawaban kamu sudah dikumpulkan otomatis.');
        $data = $request->validate([
            'answers' => ['required', 'array'],
            'answers.*' => ['nullable', 'string', 'max:5000'],
        ]);

        $ids = $a->layout['questions'];
        $given = collect($data['answers'])->filter(fn ($v, $id) => in_array((int) $id, $ids, true));
        $a->answers = array_replace($a->answers ?? [], $given->mapWithKeys(fn ($v, $id) => [(int) $id => $v])->all());
        $a->save();

        return ['data' => ['saved' => count($a->answers), 'remaining_seconds' => $this->remaining($a)]];
    }

    /** Kumpulkan. Body opsional answers[...] supaya jawaban terakhir ikut tersimpan. */
    public function submit(Request $request, int $attempt)
    {
        $a = $this->attempt($request, $attempt);
        if (! $a->isFinished() && $request->has('answers')) {
            $this->save($request, $attempt);
            $a->refresh();
        }
        $a->finalize();

        return ['data' => $this->presentResult($a)];
    }

    /** Pembahasan: hanya setelah ujian ditutup dan kalau diizinkan admin/tutor. */
    public function review(Request $request, int $attempt)
    {
        $a = $this->attempt($request, $attempt);
        $e = $a->exam;
        abort_unless($a->isFinished() && $e->review_after_close && $e->hasClosed(), 403,
            'Pembahasan belum dibuka.');

        $points = $a->pointsPerQuestion();
        $answers = $a->answers ?? [];
        $byId = $e->questions->keyBy('id');

        return ['data' => [
            ...$this->presentResult($a),
            'questions' => collect($a->layout['questions'])->filter(fn ($id) => $byId->has($id))->values()
                ->map(function ($id, $i) use ($byId, $answers, $points) {
                    $q = $byId[$id];

                    return [
                        'number' => $i + 1,
                        'type' => $q->type,
                        'question' => $q->question,
                        'your_answer' => $q->givenLabel($answers[$id] ?? null),
                        'correct_answer' => $q->isEssay() ? null : $q->answerLabel(),
                        'points' => $points[$id],
                        'max_points' => $q->points,
                    ];
                }),
        ]];
    }

    private function remaining(ExamAttempt $a): int
    {
        return max(0, (int) now()->diffInSeconds($a->deadline_at, false));
    }

    private function presentResult(ExamAttempt $a): array
    {
        $e = $a->exam;

        return [
            'attempt_id' => $a->id,
            'exam_id' => $e->id,
            'title' => $e->title,
            'submitted_at' => $a->submitted_at?->toIso8601String(),
            'score' => $e->show_score ? $a->score : null,
            'score_hidden' => ! $e->show_score,
            'waiting_grading' => $a->score === null,
            'can_review' => $e->review_after_close && $e->hasClosed(),
        ];
    }

    /** Soal sesuai urutan percobaan ini, tanpa kunci jawaban. Pilihan PG dikirim dengan index aslinya. */
    private function presentAttempt(ExamAttempt $a): array
    {
        if ($a->isFinished()) {
            return ['finished' => true, 'result' => $this->presentResult($a)];
        }
        $e = $a->exam;
        $byId = $e->questions->keyBy('id');
        $answers = $a->answers ?? [];

        return [
            'finished' => false,
            'attempt_id' => $a->id,
            'exam_id' => $e->id,
            'title' => $e->title,
            'course_name' => $e->course->name ?? '',
            'deadline_at' => $a->deadline_at->toIso8601String(),
            'remaining_seconds' => $this->remaining($a),
            'questions' => collect($a->layout['questions'])->filter(fn ($id) => $byId->has($id))->values()
                ->map(function ($id) use ($byId, $a, $answers) {
                    $q = $byId[$id];
                    $order = $a->layout['options'][$id] ?? array_keys($q->options ?? []);

                    return [
                        'id' => $q->id,
                        'type' => $q->type,
                        'question' => $q->question,
                        'points' => $q->points,
                        'options' => $q->type === 'pg'
                            ? collect($order)->filter(fn ($i) => isset($q->options[$i]))
                                ->map(fn ($i) => ['value' => (string) $i, 'text' => $q->options[$i]])->values()
                            : ($q->type === 'bs' ? [['value' => 'true', 'text' => 'Benar'], ['value' => 'false', 'text' => 'Salah']] : []),
                        'answer' => isset($answers[$id]) ? (string) $answers[$id] : null,
                    ];
                }),
        ];
    }
}
