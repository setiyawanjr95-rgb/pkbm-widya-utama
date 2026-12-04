<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ujian berwaktu (CBT): jadwal buka-tutup, durasi, jatah percobaan, nilai dihitung server.
        Schema::create('exams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->dateTime('opens_at');
            $table->dateTime('closes_at');
            $table->unsignedSmallInteger('duration_minutes');
            $table->unsignedTinyInteger('max_attempts')->default(1);
            $table->boolean('shuffle_questions')->default(true);
            $table->boolean('shuffle_options')->default(true);
            $table->boolean('show_score')->default(true); // nilai langsung tampil setelah selesai
            $table->boolean('review_after_close')->default(false); // kunci jawaban bisa dilihat setelah ujian ditutup
            $table->boolean('require_face')->default(false); // mulai ujian wajib selfie cocok wajah
            $table->boolean('published')->default(false);
            $table->timestamps();
        });

        Schema::create('exam_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->string('type'); // pg, bs, isian, esai
            $table->text('question');
            $table->json('options')->nullable(); // pg: daftar pilihan
            $table->json('answer')->nullable(); // pg: index, bs: true/false, isian: daftar jawaban yang diterima
            $table->unsignedSmallInteger('points')->default(1);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('exam_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->dateTime('started_at');
            $table->dateTime('deadline_at');
            $table->dateTime('submitted_at')->nullable();
            $table->json('layout'); // urutan soal + urutan pilihan per soal untuk percobaan ini
            $table->json('answers')->nullable(); // id soal => jawaban
            $table->json('essay_points')->nullable(); // id soal esai => poin dari tutor
            $table->unsignedTinyInteger('score')->nullable(); // 0-100, null kalau esai belum dinilai
            $table->float('face_score')->nullable();
            $table->timestamps();
            $table->index(['exam_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_attempts');
        Schema::dropIfExists('exam_questions');
        Schema::dropIfExists('exams');
    }
};
