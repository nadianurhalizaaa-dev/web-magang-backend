<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('logbooks', function (Blueprint $table) {
            if (! Schema::hasColumn('logbooks', 'video_kegiatan')) {
                $table->string('video_kegiatan', 255)->nullable()->after('foto_kegiatan');
            }
        });
    }

    public function down(): void
    {
        Schema::table('logbooks', function (Blueprint $table) {
            if (Schema::hasColumn('logbooks', 'video_kegiatan')) {
                $table->dropColumn('video_kegiatan');
            }
        });
    }
};

