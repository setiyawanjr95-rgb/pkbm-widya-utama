<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kelas warga belajar di tiap tahun ajaran, supaya rapor tahun lalu tetap pakai mapel kelas lama
        // setelah kenaikan kelas. academic_year 2026 = tahun ajaran 2026/2027.
        Schema::create('student_class_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('academic_year');
            $table->string('paket');
            $table->string('kelas');
            $table->string('result')->nullable(); // naik, tinggal, lulus (diisi saat kenaikan kelas)
            $table->timestamps();
            $table->unique(['student_id', 'academic_year']);
        });

        Schema::table('students', function (Blueprint $table) {
            $table->date('graduated_at')->nullable()->after('active');
        });

        // Kelas sekarang dicatat sebagai kelas tahun ajaran berjalan.
        $now = now();
        $year = $now->month >= 7 ? $now->year : $now->year - 1;
        DB::table('students')->orderBy('id')->each(function ($s) use ($year, $now) {
            DB::table('student_class_histories')->insert([
                'student_id' => $s->id, 'academic_year' => $year, 'paket' => $s->paket, 'kelas' => $s->kelas,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn('graduated_at');
        });
        Schema::dropIfExists('student_class_histories');
    }
};
