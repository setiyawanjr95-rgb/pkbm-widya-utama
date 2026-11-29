<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learning_materials', function (Blueprint $table) {
            $table->string('h5p_file')->nullable()->after('url'); // file .h5p asli (disk local)
            $table->string('h5p_dir')->nullable()->after('h5p_file'); // hasil bongkar (disk public)
            $table->string('h5p_main')->nullable()->after('h5p_dir'); // library utama, misal H5P.InteractiveVideo
        });
    }

    public function down(): void
    {
        Schema::table('learning_materials', function (Blueprint $table) {
            $table->dropColumn(['h5p_file', 'h5p_dir', 'h5p_main']);
        });
    }
};
