<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schedules', function (Blueprint $table) {
            $table->string('meeting_url')->nullable()->after('room'); // link Google Meet / Zoom / Jitsi
            // Jadwal tanpa absen tidak dihitung alpa. Jadwal lama (sebelum fitur absen) di-set false.
            $table->boolean('track_attendance')->default(true)->after('meeting_url');
        });
        DB::table('schedules')->update(['track_attendance' => false]);

        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('status'); // hadir, izin, sakit, alpa
            $table->text('note')->nullable();
            $table->string('proof_path')->nullable(); // foto surat izin/sakit
            $table->timestamp('checked_in_at')->nullable();
            $table->string('source')->default('app'); // app = absen sendiri, admin = diisi/dikoreksi admin
            $table->timestamps();
            $table->unique(['schedule_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
        Schema::table('schedules', function (Blueprint $table) {
            $table->dropColumn(['meeting_url', 'track_attendance']);
        });
    }
};
