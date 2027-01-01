<?php

namespace Tests\Feature;

use App\Models\AkunJurnal;
use App\Models\User;
use App\Services\Accounting\JurnalService;
use App\Services\BukuBesarService;
use App\Services\LaporanLabaRugiService;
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
            $t->string('ket')->nullable(); $t->unsignedBigInteger('detail_id')->nullable(); $t->timestamps();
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
            $t->string('source_batch_filter')->nullable(); $t->unsignedBigInteger('cabang_id')->nullable();
            $t->unsignedBigInteger('reverses_jurnal_id')->nullable(); $t->boolean('idempoten_aktif')->default(true);
            $t->string('idempoten_kunci')->unique(); $t->timestamps();
        });
        Schema::create('akun_jurnal_audit_logs', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('jurnal_id'); $t->string('action'); $t->unsignedBigInteger('user_id')->nullable();
            $t->json('before_state')->nullable(); $t->json('after_state')->nullable(); $t->timestamps();
        });
        Schema::create('tutup_buku_tahunans', function (Blueprint $t) {
            $t->id(); $t->integer('tahun')->unique(); $t->integer('jurnal_id');
            $t->integer('akun_modal_id'); $t->bigInteger('laba_buku_besar');
            $t->integer('user_id')->nullable(); $t->timestamps();
        });
        $migration = require database_path('migrations/2027_01_01_000001_create_tutup_laporan_tahunans_table.php');
        $migration->up();
        $migration = require database_path('migrations/2027_01_01_000002_add_akun_modal_to_tutup_laporan_tahunans_table.php');
        $migration->up();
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

    public function test_penyesuaian_dicatat_pada_tahun_baru_masuk_ke_periode_jurnal(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-01-01 08:00:00'));
        $service = app(TutupBukuTahunanService::class);
        $jurnalService = app(JurnalService::class);
        $data = [
            'tanggal' => '2025-12-31',
            'akun_debet_id' => 2,
            'akun_kredit_id' => 3,
            'jumlah' => 50,
            'keterangan' => 'Penyesuaian biaya',
            'referensi' => '8af3da13-e31d-45cc-ae13-2435fb19d333',
        ];

        $service->catatPenyesuaian($data, $jurnalService);
        $service->catatPenyesuaian($data, $jurnalService);
        $this->assertDatabaseCount('akun_jurnals', 1);
        $jurnal = AkunJurnal::firstOrFail();
        $this->assertSame('2025-12-31', $jurnal->tanggal->toDateString());
        $this->assertSame('2026-01-01 08:00:00', $jurnal->created_at->toDateTimeString());
        $this->assertSame(450, (int) $service->saldoSementara(2025)->firstWhere('id', 2)->saldo);

        $service->tutup(2025, 3, null);
        $this->assertDatabaseHas('tutup_buku_tahunans', ['tahun' => 2025, 'laba_buku_besar' => 550]);
        $this->assertSame('2026-01-01', AkunJurnal::where('nomor', 'TB-2025')->firstOrFail()->tanggal->toDateString());
        $this->assertSame(450, (int) $service->saldoSementara(2025)->firstWhere('id', 2)->saldo);

        $this->expectException(ValidationException::class);
        $service->catatPenyesuaian($data, $jurnalService);
    }

    public function test_penutupan_laporan_menyimpan_angka_tanpa_jurnal_dan_menolak_pratinjau_lama(): void
    {
        $service = app(TutupBukuTahunanService::class);
        DB::table('buku_besars')->whereIn('akun_detail_id', [1, 2])->update(['debet' => 0, 'kredit' => 0]);
        $laporan = ['omzet' => 1000, 'hpp' => 400, 'labaBersih' => 600];
        $versi = TutupBukuTahunanService::versiLaporan($laporan);
        $labaRugi = $this->mock(LaporanLabaRugiService::class);
        $labaRugi->shouldReceive('tahunan')->with(2025)->twice()->andReturn($laporan);

        try {
            $service->tutupLaporan(2025, str_repeat('0', 64), 3, 10, $labaRugi);
            $this->fail('Angka yang berbeda dari pratinjau tidak boleh disimpan.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('versi_laporan', $exception->errors());
            $this->assertDatabaseCount('tutup_laporan_tahunans', 0);
        }

        $user = new User();
        $user->id = 10;
        $this->actingAs($user)->withoutMiddleware()
            ->post(route('tutup-buku-tahunan.laporan.store'), [
                'tahun' => 2025,
                'versi_laporan' => $versi,
                'akun_modal_laporan_id' => 3,
            ])
            ->assertRedirect(route('tutup-buku-tahunan.index'))
            ->assertSessionHasNoErrors();
        $service->tutupLaporan(2025, $versi, 3, 20, $labaRugi);

        $arsip = DB::table('tutup_laporan_tahunans')->where('tahun', 2025)->sole();
        $this->assertSame($laporan, json_decode($arsip->laporan, true));
        $this->assertSame(3, (int) $arsip->akun_modal_id);
        $this->assertSame(10, (int) $arsip->user_id);
        $this->assertSame(600, $service->labaDitahan(3)->sum('nilai'));
        $this->assertDatabaseCount('akun_jurnals', 0);
        $this->assertDatabaseCount('buku_besars', 3);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Tahun ini sudah ditutup.');
        $service->tutup(2025, 3, null);
    }

    public function test_saldo_modal_pada_tanggal_tutup_memakai_saldo_bawaan_dan_mutasi_sampai_tanggal_itu(): void
    {
        DB::table('akun_last_saldos')->insert(['akun_detail_id' => 3, 'tahun' => 2025, 'saldo' => 215018000]);
        DB::table('buku_besars')->insert([
            ['akun_detail_id' => 3, 'debet' => 100, 'kredit' => 0, 'kode' => 'lain', 'created_at' => '2026-01-01 07:00:00'],
            ['akun_detail_id' => 3, 'debet' => 200, 'kredit' => 0, 'kode' => 'lain', 'created_at' => '2026-01-01 09:00:00'],
        ]);

        $service = app(BukuBesarService::class);
        $this->assertSame(215018100.0, $service->saldoTersedia(3, \Carbon\Carbon::parse('2026-01-01 08:00:00')));
    }
}
