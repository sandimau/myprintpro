<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('absensis', 'jam_pulang')) {
            Schema::table('absensis', function (Blueprint $table) {
                $table->time('jam_pulang')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('absensis', 'jam_pulang')) {
            Schema::table('absensis', function (Blueprint $table) {
                $table->dropColumn('jam_pulang');
            });
        }
    }
};
