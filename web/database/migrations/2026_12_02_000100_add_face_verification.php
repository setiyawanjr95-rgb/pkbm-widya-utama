<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            // null = belum daftar, pending = menunggu admin, approved = terverifikasi, rejected = ditolak
            $table->string('face_status')->nullable()->after('active');
            $table->string('face_photo_path')->nullable()->after('face_status'); // foto acuan (disk local, privat)
            $table->text('face_embedding')->nullable()->after('face_photo_path'); // ciri wajah SFace (JSON 128 angka)
            $table->timestamp('face_consent_at')->nullable()->after('face_embedding');
            $table->timestamp('face_reviewed_at')->nullable()->after('face_consent_at');
            $table->string('face_note')->nullable()->after('face_reviewed_at'); // alasan ditolak
        });

        Schema::table('attendances', function (Blueprint $table) {
            $table->string('selfie_path')->nullable()->after('proof_path'); // dihapus otomatis setelah 90 hari
            $table->decimal('face_score', 5, 3)->nullable()->after('selfie_path'); // kemiripan dengan foto acuan
        });
    }

    public function down(): void
    {
        Schema::table('attendances', fn (Blueprint $t) => $t->dropColumn(['selfie_path', 'face_score']));
        Schema::table('students', fn (Blueprint $t) => $t->dropColumn([
            'face_status', 'face_photo_path', 'face_embedding', 'face_consent_at', 'face_reviewed_at', 'face_note',
        ]));
    }
};
