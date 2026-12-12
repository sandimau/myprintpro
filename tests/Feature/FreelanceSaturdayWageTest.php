<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\AbsensiController;
use App\Models\Member;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class FreelanceSaturdayWageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        config()->set('app.url', 'http://localhost');
        URL::forceRootUrl('http://localhost');
        DB::purge('sqlite');
        $this->withoutMiddleware([
            \App\Http\Middleware\Authenticate::class,
            \App\Http\Middleware\RestrictKontenRole::class,
            \App\Http\Middleware\LoadSistemConfig::class,
            \App\Http\Middleware\EnsureCabangAktif::class,
        ]);

        Schema::create('cabangs', function (Blueprint $table) {
            $table->id();
        });
        DB::table('cabangs')->insert(['id' => 1]);
        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cabang_id');
            $table->string('nama_lengkap');
            $table->string('no_telp');
            $table->string('jenis');
            $table->string('tipe_kerja')->default('wfo');
            $table->boolean('status')->default(true);
            $table->integer('upah')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        $migration = require database_path('migrations/2026_12_13_000001_add_upah_sabtu_to_members_table.php');
        $migration->up();
        Schema::create('absensis', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('member_id');
            $table->date('tanggal');
            $table->string('jenis');
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('freelance_tagihans', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('member_id');
            $table->unsignedBigInteger('absensi_id');
            $table->date('tanggal');
            $table->integer('nominal_upah');
            $table->string('dibayar');
            $table->string('keterangan');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function test_saturday_rate_can_be_created_updated_and_cleared(): void
    {
        $payload = $this->memberData();
        $this->postJson(route('freelance.store'), $payload)->assertOk();
        $member = Member::firstOrFail();
        $this->assertEquals(60000, $member->upah_sabtu);

        $payload['upah_sabtu'] = 55000;
        $this->patchJson(route('freelance.update', $member), $payload)->assertOk();
        $this->assertEquals(55000, $member->fresh()->upah_sabtu);

        $payload['upah_sabtu'] = '';
        $this->patchJson(route('freelance.update', $member), $payload)->assertOk();
        $this->assertNull($member->fresh()->upah_sabtu);
    }

    public function test_negative_saturday_rate_is_rejected(): void
    {
        $payload = array_merge($this->memberData(), ['upah_sabtu' => -1]);
        $this->postJson(route('freelance.store'), $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('upah_sabtu');
        $member = Member::create($this->memberData());
        $this->patchJson(route('freelance.update', $member), $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('upah_sabtu');
        $this->assertEquals(60000, $member->fresh()->upah_sabtu);
    }

    public function test_bills_use_attendance_date_and_duplicate_sync_preserves_original_wage(): void
    {
        $member = Member::create($this->memberData());
        Carbon::setTestNow('2026-12-14 09:00:00');

        try {
            foreach (['2026-12-11' => 100000, '2026-12-12' => 60000, '2026-12-13' => 100000] as $date => $wage) {
                $this->assertTrue($this->saveAttendance($member, $date));
                $this->assertDatabaseHas('freelance_tagihans', [
                    'member_id' => $member->id, 'tanggal' => $date, 'nominal_upah' => $wage,
                ]);
            }
            $member->update(['upah_sabtu' => 70000]);
            $this->assertFalse($this->saveAttendance($member, '2026-12-12'));
            $this->assertDatabaseCount('freelance_tagihans', 3);
            $this->assertDatabaseHas('freelance_tagihans', ['tanggal' => '2026-12-12', 'nominal_upah' => 60000]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_empty_saturday_rate_falls_back_but_zero_is_respected(): void
    {
        foreach ([[null, 100000], [0, 0]] as [$rate, $expected]) {
            $member = Member::create(array_merge($this->memberData(), [
                'upah_sabtu' => $rate,
            ]));
            $this->saveAttendance($member, '2026-12-12');
            $this->assertDatabaseHas('freelance_tagihans', [
                'member_id' => $member->id, 'nominal_upah' => $expected,
            ]);
        }
    }

    public function test_saturday_wage_does_not_require_a_regular_wage(): void
    {
        $member = Member::create(array_merge($this->memberData(), ['upah' => null]));
        $this->saveAttendance($member, '2026-12-12');
        $this->assertDatabaseHas('freelance_tagihans', ['member_id' => $member->id, 'nominal_upah' => 60000]);
    }

    private function saveAttendance(Member $member, string $date): bool
    {
        $controller = new class extends AbsensiController
        {
            public function save(array $data): bool
            {
                return $this->simpanAbsensi($data);
            }
        };

        return $controller->save(['member_id' => $member->id, 'tanggal' => $date, 'jenis' => 'hadir']);
    }

    private function memberData(): array
    {
        return [
            'cabang_id' => 1, 'nama_lengkap' => 'Freelance Sabtu', 'no_telp' => '08123456789',
            'jenis' => 'freelance', 'status' => 1, 'upah' => 100000, 'upah_sabtu' => 60000,
        ];
    }
}
