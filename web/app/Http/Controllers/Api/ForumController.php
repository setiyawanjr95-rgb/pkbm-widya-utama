<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\ForumReply;
use App\Models\ForumTopic;
use App\Models\StudentNotification;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Forum tanya-jawab per mapel. Dipakai warga belajar (mapel kelasnya) dan tutor/admin
 * (mapel yang diampu / semua). Staf bisa sematkan, kunci, hapus, dan tandai jawaban.
 */
class ForumController extends Controller
{
    private const PHOTO = ['nullable', 'image', 'max:8192'];

    /** Mapel yang boleh dibuka user ini. */
    private function courses(User $user): Builder
    {
        if ($user->isStaff()) {
            return $user->manageableCourses();
        }
        $student = $user->student ?? abort(403, 'Akun ini tidak punya akses forum.');

        return $student->courses();
    }

    private function course(Request $request, int $id): Course
    {
        return $this->courses($request->user())->findOrFail($id);
    }

    private function topic(Request $request, int $id): ForumTopic
    {
        $topic = ForumTopic::with('course')->findOrFail($id);
        $this->course($request, $topic->course_id);

        return $topic;
    }

    private static function author(User $u): array
    {
        return ['id' => $u->id, 'name' => $u->name, 'role' => $u->role];
    }

    private static function photoUrl(?string $path): ?string
    {
        return $path ? Storage::disk('public')->url($path) : null;
    }

    private function presentTopic(ForumTopic $t, User $me): array
    {
        return [
            'id' => $t->id,
            'course_id' => $t->course_id,
            'course_name' => $t->course->name,
            'title' => $t->title,
            'body' => $t->body,
            'photo_url' => self::photoUrl($t->photo_path),
            'author' => self::author($t->user),
            'pinned' => $t->pinned,
            'locked' => $t->locked,
            'replies_count' => $t->replies_count ?? $t->replies->count(),
            // Sudah ada balasan dari tutor/admin (tanda pertanyaan sudah dijawab).
            'answered' => (bool) ($t->staff_replies_count ?? $t->replies->contains(fn (ForumReply $r) => $r->user->isStaff())),
            'created_at' => $t->created_at->toIso8601String(),
            'last_activity_at' => $t->last_activity_at->toIso8601String(),
            'can_delete' => $me->isStaff() || $t->user_id === $me->id,
            'can_moderate' => $me->isStaff(),
        ];
    }

    private function presentReply(ForumReply $r, User $me): array
    {
        return [
            'id' => $r->id,
            'body' => $r->body,
            'photo_url' => self::photoUrl($r->photo_path),
            'author' => self::author($r->user),
            'is_answer' => $r->is_answer,
            'created_at' => $r->created_at->toIso8601String(),
            'can_delete' => $me->isStaff() || $r->user_id === $me->id,
        ];
    }

    /** Daftar mapel + jumlah topik, untuk layar pilih mapel. */
    public function forumCourses(Request $request)
    {
        $items = $this->courses($request->user())->withCount('forumTopics')
            ->withMax('forumTopics', 'last_activity_at')
            ->orderBy('name')->get()
            ->map(fn (Course $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'group' => trim("{$c->paket} · {$c->kelas}", ' ·'),
                'topics_count' => $c->forum_topics_count,
                'last_activity_at' => $c->forum_topics_max_last_activity_at
                    ? Carbon::parse($c->forum_topics_max_last_activity_at)->toIso8601String() : null,
            ]);

        return ['data' => $items];
    }

    public function index(Request $request, int $course)
    {
        $me = $request->user();
        $c = $this->course($request, $course);
        $topics = $c->forumTopics()->with(['user', 'course'])
            ->withCount(['replies', 'replies as staff_replies_count' => fn ($q) => $q->whereHas('user', fn ($u) => $u->whereIn('role', ['admin', 'tutor']))])
            ->orderByDesc('pinned')->orderByDesc('last_activity_at')->limit(200)->get()
            ->map(fn (ForumTopic $t) => $this->presentTopic($t, $me));

        return ['data' => $topics];
    }

    public function store(Request $request, int $course)
    {
        $me = $request->user();
        $c = $this->course($request, $course);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
            'photo' => self::PHOTO,
        ]);
        $topic = $c->forumTopics()->create([
            'user_id' => $me->id,
            'title' => $data['title'],
            'body' => $data['body'],
            'photo_path' => $request->file('photo')?->store("forum/{$c->id}", 'public'),
        ]);
        // Topik dari tutor (misalnya pertanyaan diskusi) diberitahukan ke semua siswa kelasnya.
        if ($me->isStaff()) {
            StudentNotification::broadcast($c->students()->pluck('id'), 'diskusi', 'Diskusi baru', "{$c->name}: {$topic->title}");
        }

        return response()->json(['data' => $this->presentTopic($topic->load(['user', 'course', 'replies']), $me)], 201);
    }

    public function show(Request $request, int $topic)
    {
        $me = $request->user();
        $t = $this->topic($request, $topic)->load(['user', 'replies.user']);

        return ['data' => [
            ...$this->presentTopic($t, $me),
            'replies' => $t->replies->map(fn (ForumReply $r) => $this->presentReply($r, $me))->values(),
        ]];
    }

    public function reply(Request $request, int $topic)
    {
        $me = $request->user();
        $t = $this->topic($request, $topic);
        abort_if($t->locked && ! $me->isStaff(), 423, 'Topik ini sudah dikunci tutor.');
        $data = $request->validate(['body' => ['required', 'string', 'max:5000'], 'photo' => self::PHOTO]);

        $reply = $t->replies()->create([
            'user_id' => $me->id,
            'body' => $data['body'],
            'photo_path' => $request->file('photo')?->store("forum/{$t->course_id}", 'public'),
        ]);
        $t->forceFill(['last_activity_at' => now()])->save();

        // Beri tahu pembuat topik (kalau warga belajar dan bukan dia sendiri yang membalas).
        if ($t->user_id !== $me->id && ($owner = $t->user->student)) {
            $who = $me->isStaff() ? 'Tutor' : $me->name;
            StudentNotification::broadcast([$owner->id], 'diskusi', 'Balasan baru', "{$who} membalas \"{$t->title}\"");
        }

        return response()->json(['data' => $this->presentReply($reply->load('user'), $me)], 201);
    }

    public function destroy(Request $request, int $topic)
    {
        $t = $this->topic($request, $topic);
        abort_unless($request->user()->isStaff() || $t->user_id === $request->user()->id, 403, 'Bukan topik kamu.');
        $t->delete();

        return ['data' => ['deleted' => true]];
    }

    public function destroyReply(Request $request, int $reply)
    {
        $r = ForumReply::findOrFail($reply);
        $this->topic($request, $r->forum_topic_id);
        abort_unless($request->user()->isStaff() || $r->user_id === $request->user()->id, 403, 'Bukan balasan kamu.');
        $r->delete();

        return ['data' => ['deleted' => true]];
    }

    /** Staf: sematkan / kunci topik. Body: pinned, locked (boolean, opsional). */
    public function moderate(Request $request, int $topic)
    {
        abort_unless($request->user()->isStaff(), 403, 'Khusus tutor/admin.');
        $t = $this->topic($request, $topic);
        $t->update($request->validate(['pinned' => ['sometimes', 'boolean'], 'locked' => ['sometimes', 'boolean']]));

        return ['data' => $this->presentTopic($t->load(['user', 'replies.user']), $request->user())];
    }

    /** Staf: tandai / batalkan balasan sebagai jawaban tutor. */
    public function markAnswer(Request $request, int $reply)
    {
        abort_unless($request->user()->isStaff(), 403, 'Khusus tutor/admin.');
        $r = ForumReply::findOrFail($reply);
        $t = $this->topic($request, $r->forum_topic_id);
        $r->update(['is_answer' => ! $r->is_answer]);
        if ($r->is_answer && ($owner = $t->user->student) && $t->user_id !== $r->user_id) {
            StudentNotification::broadcast([$owner->id], 'diskusi', 'Pertanyaan terjawab', "Tutor menandai jawaban untuk \"{$t->title}\"");
        }

        return ['data' => $this->presentReply($r->load('user'), $request->user())];
    }
}
