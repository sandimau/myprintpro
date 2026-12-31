<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('produk_sewas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabang_id')->nullable()->constrained('cabangs')->nullOnDelete();
            $table->foreignId('produk_id')->constrained('produks');
            $table->foreignId('kontak_id')->constrained('kontaks');
            $table->date('tanggal_mulai');
            $table->unsignedSmallInteger('waktu_sewa');
            $table->unsignedBigInteger('harga');
            $table->unsignedBigInteger('saldo');
            $table->string('keterangan')->nullable();
            $table->foreignId('akun_detail_id')->nullable()->constrained('akun_details');
            $table->foreignId('akun_dimuka_id')->constrained('akun_details');
            $table->timestamps();
            $table->index(['saldo', 'tanggal_mulai']);
        });

        Schema::create('produk_sewa_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sewa_id')->constrained('produk_sewas');
            $table->date('tanggal');
            $table->char('kode', 3);
            $table->unsignedBigInteger('debet')->default(0);
            $table->unsignedBigInteger('kredit')->default(0);
            $table->foreignId('jurnal_id')->nullable()->constrained('akun_jurnals');
            $table->unique(['sewa_id', 'kode', 'tanggal']);
        });

        DB::transaction(function () {
            $kategori = DB::table('akun_kategoris')->whereNull('deleted_at');
            $aset = (clone $kategori)->where('nama', 'aset tetap')->value('akun_id');
            $operasional = (clone $kategori)->where('nama', 'operasional')->value('id');
            $asetLancar = (clone $kategori)->where('nama', 'aset lancar')->value('id');

            if (! $asetLancar && $aset) {
                $asetLancar = DB::table('akun_kategoris')->insertGetId([
                    'nama' => 'aset lancar',
                    'akun_id' => $aset,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            foreach (['11501 Sewa Dibayar Dimuka' => $asetLancar, '52204 Beban Sewa' => $operasional] as $nama => $id) {
                if ($id && ! DB::table('akun_details')->where('nama', 'like', substr($nama, 0, 5) . ' %')->whereNull('deleted_at')->exists()) {
                    DB::table('akun_details')->insert([
                        'nama' => $nama,
                        'akun_kategori_id' => $id,
                        'saldo' => 0,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('produk_sewa_details');
        Schema::dropIfExists('produk_sewas');
        // Akun bisa sudah dipakai transaksi lainnya.
    }
};
