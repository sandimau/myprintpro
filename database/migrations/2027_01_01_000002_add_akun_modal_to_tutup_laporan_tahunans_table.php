<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tutup_laporan_tahunans', function (Blueprint $table) {
            $table->foreignId('akun_modal_id')->nullable()->constrained('akun_details')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tutup_laporan_tahunans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('akun_modal_id');
        });
    }
};
