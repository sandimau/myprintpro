<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\PenggajianController;
use App\Models\Member;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class FreelancePenggajianKasbonTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        config()->set('app.url', 'http://localhost');
        URL::forceRootUrl('http://localhost');
        DB::purge('sqlite');
        $this->withoutMiddleware();

        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->string('nama_lengkap');
            $table->string('jenis')->default('freelance');
            $table->integer('upah');
            $table->integer('upah_sabtu')->nullable();
            $table->integer('lembur');
            $table->softDeletes();
        });
        Schema::create('akun_kategoris', function (Blueprint $table) {
            $table->id();
            $table->softDeletes();
        });
        DB::table('akun_kategoris')->insert(['id' => 1]);
        Schema::create('akun_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('akun_kategori_id')->default(1);
            $table->string('nama');
            $table->integer('saldo')->nullable();
            $table->softDeletes();
        });
        Schema::create('akun_last_saldos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('akun_detail_id');
            $table->integer('tahun');
            $table->integer('saldo');
            $table->timestamps();
        });
        Schema::create('kasbons', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('member_id');
            $table->integer('saldo');
            $table->integer('pengeluaran')->nullable();
            $table->string('keterangan')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('freelance_tagihans', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('member_id');
            $table->date('tanggal');
            $table->integer('nominal_upah');
            $table->string('dibayar');
            $table->unsignedBigInteger('penggajian_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('lemburs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('member_id');
            $table->string('dibayar');
            $table->string('status');
            $table->integer('jam');
            $table->string('keterangan')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('penggajians', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('member_id');
            $table->unsignedBigInteger('akun_detail_id');
            $table->integer('jam_lembur');
            $table->integer('lembur');
            $table->integer('pokok');
            $table->integer('kasbon');
            $table->integer('jumlah_lain');
            $table->string('lain_lain')->nullable();
            $table->integer('total');
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('buku_besars', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('akun_detail_id');
            $table->string('ket');
            $table->string('kode');
            $table->integer('kredit');
            $table->integer('debet');
            $table->timestamps();
        });
    }

    public function test_kasbon_deducts_from_freelance_pay_and_balance(): void
    {
        [$memberId, $akunId] = $this->seedFreelance(150000, 200000);
        DB::table('lemburs')->insert([
            'member_id' => $memberId,
            'dibayar' => 'belum',
            'status' => 'approved',
            'jam' => 1,
        ]);

        $form = app(PenggajianController::class)->createFreelance(Member::findOrFail($memberId));
        $this->assertSame(150000, $form->getData()['totalKasbon']);
        $compiledForm = app('blade.compiler')->compileString(file_get_contents(
            resource_path('views/admin/penggajians/createFreelance.blade.php')
        ));
        $this->assertStringContainsString('name="kasbon"', $compiledForm);

        $this->postJson('/admin/freelance/penggajian/create', [
            'member_id' => $memberId,
            'akun_detail_id' => $akunId,
            'jumlah_hari' => 1,
            'jumlah_lain' => 5000,
            'kasbon' => 100000,
            'total' => 999999,
        ])->assertOk();

        $this->assertDatabaseHas('penggajians', [
            'member_id' => $memberId,
            'pokok' => 1,
            'kasbon' => 100000,
            'total' => 125000,
        ]);
        $this->assertDatabaseHas('kasbons', [
            'member_id' => $memberId,
            'pengeluaran' => 100000,
            'saldo' => 50000,
        ]);
        $this->assertDatabaseHas('buku_besars', ['kredit' => 125000]);
        $this->assertDatabaseHas('freelance_tagihans', ['member_id' => $memberId, 'dibayar' => 'sudah']);
    }

    public function test_kasbon_cannot_exceed_balance_or_pay(): void
    {
        [$memberId, $akunId] = $this->seedFreelance(150000, 100000);
        $payload = [
            'member_id' => $memberId,
            'akun_detail_id' => $akunId,
            'jumlah_hari' => 1,
            'kasbon' => 160000,
        ];

        $this->postJson('/admin/freelance/penggajian/create', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('kasbon');
        $this->postJson('/admin/freelance/penggajian/create', array_merge($payload, ['kasbon' => 120000]))
            ->assertUnprocessable()->assertJsonValidationErrors('kasbon');

        $this->assertDatabaseCount('penggajians', 0);
        $this->assertDatabaseCount('kasbons', 1);
        $this->assertDatabaseCount('buku_besars', 0);
    }

    public function test_kasbon_also_deducts_from_manual_day_pay(): void
    {
        [$memberId, $akunId] = $this->seedFreelance(150000, 100000);
        DB::table('freelance_tagihans')->delete();

        $this->postJson('/admin/freelance/penggajian/create', [
            'member_id' => $memberId,
            'akun_detail_id' => $akunId,
            'jumlah_hari' => 2,
            'kasbon' => 50000,
        ])->assertOk();

        $this->assertDatabaseHas('penggajians', [
            'member_id' => $memberId,
            'pokok' => 2,
            'kasbon' => 50000,
            'total' => 150000,
        ]);
        $this->assertDatabaseHas('kasbons', [
            'member_id' => $memberId,
            'pengeluaran' => 50000,
            'saldo' => 100000,
        ]);
    }

    public function test_form_only_lists_approved_unpaid_overtime(): void
    {
        [$memberId] = $this->seedFreelance(0, 100000);
        foreach ([
            ['jam' => 5, 'dibayar' => 'belum', 'status' => 'approved', 'keterangan' => 'Belum dibayar'],
            ['jam' => 3, 'dibayar' => 'sudah', 'status' => 'approved', 'keterangan' => 'Sudah dibayar'],
            ['jam' => 2, 'dibayar' => 'belum', 'status' => 'waiting', 'keterangan' => 'Belum disetujui'],
        ] as $lembur) {
            DB::table('lemburs')->insert(array_merge(['member_id' => $memberId], $lembur));
        }

        $form = app(PenggajianController::class)->createFreelance(Member::findOrFail($memberId));
        $this->assertEquals(5, $form->getData()['jmlLembur']);
        $this->assertEquals(100000, $form->getData()['totalLembur']);
        $this->assertEquals(['Belum dibayar'], $form->getData()['lembursBelumDibayar']->pluck('keterangan')->all());
    }

    public function test_overtime_with_zero_rate_cannot_be_marked_paid(): void
    {
        [$memberId, $akunId] = $this->seedFreelance(0, 100000);
        DB::table('members')->where('id', $memberId)->update(['lembur' => 0]);
        DB::table('lemburs')->insert([
            'member_id' => $memberId, 'dibayar' => 'belum', 'status' => 'approved', 'jam' => 5,
        ]);

        $form = app(PenggajianController::class)->createFreelance(Member::findOrFail($memberId));
        $this->assertEquals(5, $form->getData()['jmlLembur']);
        $this->assertEquals(0, $form->getData()['totalLembur']);

        $this->postJson('/admin/freelance/penggajian/create', [
            'member_id' => $memberId,
            'akun_detail_id' => $akunId,
            'jumlah_hari' => 1,
        ])->assertUnprocessable()->assertJsonValidationErrors('lembur');

        $this->assertDatabaseCount('penggajians', 0);
        $this->assertDatabaseHas('lemburs', ['member_id' => $memberId, 'dibayar' => 'belum']);
        $this->assertDatabaseHas('freelance_tagihans', ['member_id' => $memberId, 'dibayar' => 'belum']);
    }

    public function test_freelance_slip_shows_daily_pay_times_days_as_base_pay(): void
    {
        [$memberId, $akunId] = $this->seedFreelance(0, 100000);
        $penggajianId = DB::table('penggajians')->insertGetId([
            'member_id' => $memberId, 'akun_detail_id' => $akunId,
            'pokok' => 3, 'jam_lembur' => 0, 'lembur' => 0,
            'kasbon' => 0, 'jumlah_lain' => 0, 'total' => 300000,
            'created_at' => now(),
        ]);

        $slip = app(PenggajianController::class)->slip(\App\Models\Penggajian::findOrFail($penggajianId));

        $this->assertSame(300000, $slip->getData()['gajiPokok']);
        $template = file_get_contents(resource_path('views/admin/penggajians/slip.blade.php'));
        $content = explode('@endsection', explode("@section('content')", $template, 2)[1], 2)[0];
        $html = Blade::render($content, $slip->getData());
        $this->assertStringContainsString('Total Hari', $html);
        $this->assertStringContainsString('3 hari', $html);
        $this->assertStringContainsString('Upah per Hari', $html);
        $this->assertStringContainsString('100.000', $html);
        $this->assertStringContainsString('300.000', $html);
        $this->assertStringNotContainsString('Tunjangan Lama Kerja', $html);
        $this->assertStringNotContainsString('Tunjangan lembur', $html);
        $this->assertStringNotContainsString('Kasbon</td>', $html);
        $this->assertStringNotContainsString('Bonus</td>', $html);
    }

    public function test_employee_slip_keeps_saved_base_pay(): void
    {
        [$memberId, $akunId] = $this->seedFreelance(0, 100000);
        DB::table('members')->where('id', $memberId)->update(['jenis' => 'karyawan']);
        $penggajianId = DB::table('penggajians')->insertGetId([
            'member_id' => $memberId, 'akun_detail_id' => $akunId,
            'pokok' => 2500000, 'jam_lembur' => 0, 'lembur' => 0,
            'kasbon' => 0, 'jumlah_lain' => 0, 'total' => 2500000,
        ]);

        $slip = app(PenggajianController::class)->slip(\App\Models\Penggajian::findOrFail($penggajianId));

        $this->assertSame(2500000, $slip->getData()['gajiPokok']);
    }

    public function test_mixed_daily_rates_are_paid_and_preserved_on_the_slip(): void
    {
        [$memberId, $akunId] = $this->seedFreelance(50000, 100000);
        DB::table('members')->where('id', $memberId)->update(['upah_sabtu' => 60000]);
        DB::table('freelance_tagihans')->insert([
            'member_id' => $memberId, 'tanggal' => '2026-12-12',
            'nominal_upah' => 60000, 'dibayar' => 'belum',
        ]);
        DB::table('lemburs')->insert([
            'member_id' => $memberId, 'dibayar' => 'belum', 'status' => 'approved', 'jam' => 1,
        ]);

        $form = app(PenggajianController::class)->createFreelance(Member::findOrFail($memberId));
        $this->assertEquals(160000, $form->getData()['totalTagihan']);

        $this->postJson('/admin/freelance/penggajian/create', [
            'member_id' => $memberId, 'akun_detail_id' => $akunId,
            'jumlah_hari' => 2, 'kasbon' => 50000, 'jumlah_lain' => 5000,
        ])->assertOk();

        $this->assertDatabaseHas('penggajians', ['pokok' => 2, 'total' => 135000]);
        $this->assertDatabaseHas('buku_besars', ['kredit' => 135000]);
        $this->assertDatabaseCount('freelance_tagihans', 2);
        $this->assertSame(0, DB::table('freelance_tagihans')->where('dibayar', 'belum')->count());

        DB::table('members')->where('id', $memberId)->update(['upah' => 200000, 'upah_sabtu' => 90000]);
        $slip = app(PenggajianController::class)->slip(\App\Models\Penggajian::firstOrFail());
        $this->assertSame(160000, $slip->getData()['gajiPokok']);
    }

    public function test_manual_pay_uses_saturday_rate_and_validates_day_count(): void
    {
        [$memberId, $akunId] = $this->seedFreelance(0, 100000);
        DB::table('freelance_tagihans')->delete();
        DB::table('members')->where('id', $memberId)->update(['upah_sabtu' => 60000]);
        $payload = [
            'member_id' => $memberId, 'akun_detail_id' => $akunId,
            'jumlah_hari' => 3, 'jumlah_hari_sabtu' => 4,
        ];
        $this->postJson('/admin/freelance/penggajian/create', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('jumlah_hari_sabtu');
        $this->assertDatabaseCount('penggajians', 0);

        $payload['jumlah_hari_sabtu'] = 1;
        $this->postJson('/admin/freelance/penggajian/create', $payload)->assertOk();
        $this->assertDatabaseHas('penggajians', ['pokok' => 3, 'total' => 260000]);
        $slip = app(PenggajianController::class)->slip(\App\Models\Penggajian::firstOrFail());
        $this->assertSame(260000, $slip->getData()['gajiPokok']);
    }

    private function seedFreelance(int $saldoKasbon, int $nominalUpah): array
    {
        $memberId = DB::table('members')->insertGetId([
            'nama_lengkap' => 'Freelance Uji',
            'upah' => 100000,
            'lembur' => 20000,
        ]);
        $akunId = DB::table('akun_details')->insertGetId(['nama' => 'Kas Uji']);
        DB::table('kasbons')->insert(['member_id' => $memberId, 'saldo' => $saldoKasbon]);
        DB::table('freelance_tagihans')->insert([
            'member_id' => $memberId,
            'tanggal' => '2026-10-20',
            'nominal_upah' => $nominalUpah,
            'dibayar' => 'belum',
        ]);

        return [$memberId, $akunId];
    }
}
