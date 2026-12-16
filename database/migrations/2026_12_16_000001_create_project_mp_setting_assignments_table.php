<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_mp_setting_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_mp_detail_id')->constrained('project_mp_details', 'id', 'mp_setting_detail_fk')->cascadeOnDelete();
            $table->unsignedBigInteger('pemproses_id');
            $table->string('pemproses_nama');
            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable();
            $table->boolean('completed')->default(false);
            $table->index(['project_mp_detail_id', 'ended_at'], 'mp_setting_detail_end_index');
            $table->index(['ended_at', 'started_at'], 'mp_setting_period_index');
        });

        // Catat pekerjaan yang masih berada di Setting saat laporan mulai dipakai.
        // Data yang sudah lewat Setting tidak mempunyai tanggal selesai yang dapat dipastikan.
        DB::table('project_mp_setting_assignments')->insertUsing(
            ['project_mp_detail_id', 'pemproses_id', 'pemproses_nama', 'started_at'],
            DB::table('project_mp_details as detail')
                ->join('pemproses as p', 'p.id', '=', 'detail.pemproses_id')
                ->join('produksis as posisi', 'posisi.id', '=', 'detail.produksi_id')
                ->where('p.kategori', 'setting')
                ->where('posisi.grup', 'Setting')
                ->whereNull('posisi.deleted_at')
                ->select('detail.id', 'p.id', 'p.nama')
                ->selectRaw('? as started_at', [now()->toDateTimeString()])
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('project_mp_setting_assignments');
    }
};
