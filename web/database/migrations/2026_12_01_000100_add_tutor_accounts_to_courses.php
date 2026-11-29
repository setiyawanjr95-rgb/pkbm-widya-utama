<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Mapel dihubungkan ke akun tutor supaya tutor bisa mengelola mapelnya lewat app.
        Schema::table('courses', function (Blueprint $table) {
            $table->foreignId('tutor_id')->nullable()->after('tutor')->constrained('users')->nullOnDelete();
        });

        // Isi otomatis dari nama tutor lama kalau sama persis dengan nama akun tutor.
        $tutors = DB::table('users')->where('role', 'tutor')->pluck('id', 'name');
        foreach (DB::table('courses')->whereNotNull('tutor')->get(['id', 'tutor']) as $course) {
            if ($id = $tutors[trim($course->tutor)] ?? null) {
                DB::table('courses')->where('id', $course->id)->update(['tutor_id' => $id]);
            }
        }

        // Pengumuman bisa ditujukan ke satu kelas, dan dicatat siapa pembuatnya.
        Schema::table('announcements', function (Blueprint $table) {
            $table->string('kelas')->nullable()->after('paket'); // null = semua kelas di paket itu
            $table->foreignId('user_id')->nullable()->after('kelas')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn('kelas');
        });
        Schema::table('courses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tutor_id');
        });
    }
};
