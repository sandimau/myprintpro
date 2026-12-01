<?php

namespace Tests\Feature;

use App\Services\TutupBukuTahunanService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TutupBukuTahunanTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        $this->travelTo(\Carbon\Carbon::parse('2026-02-01 10:00:00'));

        Schema::create('akun_kategoris', function (Blueprint $t) {
            $t->id(); $t->string('nama'); $t->softDeletes();
        });
        Schema::create('akun_details', function (Blueprint $t) {
            $t->id(); $t->string('nama'); $t->unsignedBigInteger('akun_kategori_id');
            $t->decimal('saldo', 15, 2)->default(0); $t->softDeletes();
        });
        Schema::create('buku_besars', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('akun_detail_id'); $t->unsignedBigInteger('jurnal_id')->nullable();
            $t->integer('debet'); $t->integer('kredit'); $t->string('kode');
            $t->string('ket')->nullable(); $t->timestamps();
        });
        Schema::create('akun_last_saldos', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('akun_detail_id'); $t->integer('tahun');
            $t->decimal('saldo', 15, 2); $t->timestamps(); $t->unique(['akun_detail_id', 'tahun']);
        });
        Schema::create('akun_jurnals', function (Blueprint $t) {
            $t->id(); $t->string('nomor')->unique(); $t->date('tanggal');
            $t->string('source_type')->nullable(); $t->integer('source_id')->nullable();
            $t->bigInteger('total'); $t->string('keterangan')->nullable(); $t->integer('user_id')->nullable();
            $t->string('status'); $t->timestamp('posted_at')->nullable();
            $t->string('idempoten_kunci')->unique(); $t->timestamps();
        });
        Schema::create('tutup_buku_tahunans', function (Blueprint $t) {
            $t->id(); $t->integer('tahun')->unique(); $t->integer('jurnal_id');
            $t->integer('akun_modal_id'); $t->bigInteger('laba_buku_besar');
            $t->integer('user_id')->nullable(); $t->timestamps();
        });
        DB::table('akun_kategoris')->insert([
            ['id' => 5, 'nama' => 'modal'], ['id' => 6, 'nama' => 'pendapatan'],
            ['id' => 7, 'nama' => 'operasional'], ['id' => 8, 'nama' => 'marketplace'],
        ]);
        DB::table('akun_details')->insert([
            ['id' => 1, 'nama' => 'Penjualan', 'akun_kategori_id' => 6],
            ['id' => 2, 'nama' => 'Biaya', 'akun_kategori_id' => 7],
            ['id' => 3, 'nama' => 'Modal', 'akun_kategori_id' => 5],
            ['id' => 4, 'nama' => 'Kas MP', 'akun_kategori_id' => 8],
        ]);
        DB::table('buku_besars')->insert([
            ['akun_detail_id' => 1, 'debet' => 0, 'kredit' => 1000, 'kode' => 'jual', 'created_at' => '2025-06-01'],
            ['akun_detail_id' => 2, 'debet' => 400, 'kredit' => 0, 'kode' => 'biaya', 'created_at' => '2025-06-01'],
            ['akun_detail_id' => 4, 'debet' => 1000, 'kredit' => 0, 'kode' => 'kas', 'created_at' => '2025-06-01'],
        ]);
    }

    public function test_menutup_saldo_sementara_saja_dan_mencegah_duplikat(): void
    {
        $service = app(TutupBukuTahunanService::class);
        $this->assertCount(2, $service->saldoSementara(2025));
        $service->tutup(2025, 3, null);

        $this->assertDatabaseHas('tutup_buku_tahunans', ['tahun' => 2025, 'laba_buku_besar' => 600]);
        $this->assertDatabaseHas('akun_jurnals', ['nomor' => 'TB-2025', 'total' => 1000]);
        $this->assertDatabaseHas('buku_besars', ['akun_detail_id' => 1, 'debet' => 1000, 'kredit' => 0, 'kode' => 'tbt']);
        $this->assertDatabaseHas('buku_besars', ['akun_detail_id' => 2, 'debet' => 0, 'kredit' => 400, 'kode' => 'tbt']);
        $this->assertDatabaseHas('buku_besars', ['akun_detail_id' => 3, 'debet' => 0, 'kredit' => 600, 'kode' => 'tbt']);
        $this->assertSame(1, DB::table('buku_besars')->where('akun_detail_id', 4)->count());
        $this->assertSame(0, (int) DB::table('buku_besars')->where('akun_detail_id', 1)->selectRaw('SUM(debet-kredit) AS s')->value('s'));

        $this->expectException(ValidationException::class);
        $service->tutup(2025, 3, null);
    }

    public function test_tidak_menerima_akun_non_modal(): void
    {
        try {
            app(TutupBukuTahunanService::class)->tutup(2025, 4, null);
            $this->fail('Akun kas marketplace tidak boleh menjadi modal tujuan.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('akun_modal_id', $exception->errors());
        }
        $this->assertDatabaseCount('akun_jurnals', 0);
    }
}
