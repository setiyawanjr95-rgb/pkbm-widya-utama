<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Bobot nilai akhir rapor per mapel (persen) + KKM untuk predikat.
        Schema::table('courses', function (Blueprint $table) {
            $table->unsignedTinyInteger('weight_tugas')->default(30)->after('color');
            $table->unsignedTinyInteger('weight_kuis')->default(20)->after('weight_tugas');
            $table->unsignedTinyInteger('weight_ujian')->default(50)->after('weight_kuis');
            $table->unsignedTinyInteger('kkm')->default(70)->after('weight_ujian');
        });

        // Catatan tutor/wali untuk rapor satu warga belajar di satu semester.
        Schema::create('report_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('semester', 8); // key Semester, contoh 2026-1
            $table->text('note');
            $table->timestamps();
            $table->unique(['student_id', 'semester']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_notes');
        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn(['weight_tugas', 'weight_kuis', 'weight_ujian', 'kkm']);
        });
    }
};
