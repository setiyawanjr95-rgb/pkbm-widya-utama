<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kuis/H5P baru dihitung selesai kalau nilainya >= min_score (null = asal dikerjakan).
        Schema::table('learning_materials', function (Blueprint $table) {
            $table->unsignedTinyInteger('min_score')->nullable()->after('duration_minutes');
        });
        // Materi harus dikerjakan berurutan: materi berikutnya terkunci sampai yang sebelumnya selesai.
        Schema::table('courses', function (Blueprint $table) {
            $table->boolean('sequential')->default(false)->after('finished');
        });
        // Ujian baru bisa dimulai setelah semua materi mapelnya selesai.
        Schema::table('exams', function (Blueprint $table) {
            $table->boolean('require_materials')->default(false)->after('require_face');
        });
    }

    public function down(): void
    {
        Schema::table('exams', fn (Blueprint $table) => $table->dropColumn('require_materials'));
        Schema::table('courses', fn (Blueprint $table) => $table->dropColumn('sequential'));
        Schema::table('learning_materials', fn (Blueprint $table) => $table->dropColumn('min_score'));
    }
};
