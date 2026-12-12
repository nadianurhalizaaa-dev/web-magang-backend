<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('lokasi_absensis') && ! Schema::hasColumn('lokasi_absensis', 'pembimbing_id')) {
            Schema::table('lokasi_absensis', function (Blueprint $table) {
                $table->foreignId('pembimbing_id')->nullable()->after('is_active')->constrained('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('lokasi_absensis') && Schema::hasColumn('lokasi_absensis', 'pembimbing_id')) {
            Schema::table('lokasi_absensis', function (Blueprint $table) {
                $table->dropConstrainedForeignId('pembimbing_id');
            });
        }
    }
};
