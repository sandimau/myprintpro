<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\MemberController;
use App\Http\Middleware\EnsureCabangAktif;
use App\Http\Middleware\LoadSistemConfig;
use App\Models\Absensi;
use App\Models\Member;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WfhCheckoutTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        config()->set('app.url', 'http://localhost');
        config()->set('logging.default', 'errorlog');
        URL::forceRootUrl('http://localhost');
        DB::purge('sqlite');
        $this->withoutMiddleware([LoadSistemConfig::class, EnsureCabangAktif::class]);
        Carbon::setTestNow(Carbon::parse('2026-12-10 17:05:30', 'Asia/Jakarta'));

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('password');
            $table->timestamps();
        });
        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('cabang_id');
            $table->string('nama_lengkap');
            $table->string('jenis');
            $table->string('tipe_kerja');
            $table->boolean('status');
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('absensis', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('member_id');
            $table->date('tanggal');
            $table->string('jenis');
            $table->string('sumber');
            $table->time('jam_masuk')->nullable();
            $table->time('jam_pulang')->nullable();
            $table->integer('minutes_late')->default(0);
            $table->string('keterangan')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_employees_and_freelancers_can_check_out_using_server_time(): void
    {
        foreach (['karyawan', 'freelance'] as $jenis) {
            $member = $this->loginMember(['jenis' => $jenis], 'konten');
            $attendance = $this->attendance($member, ['jenis' => 'terlambat', 'minutes_late' => 10]);

            $this->post(route('members.absenWfhPulang', $member), [
                'jam_pulang' => '23:59:00', 'tanggal' => '2026-12-09', 'member_id' => 999,
            ])->assertRedirect(route('members.absenWfh', $member))->assertSessionHas('success');

            $attendance->refresh();
            $this->assertSame('17:05:30', $attendance->jam_pulang);
            $this->assertSame('08:10:00', $attendance->jam_masuk);
            $this->assertSame('terlambat', $attendance->jenis);
            $this->assertSame(10, $attendance->minutes_late);
            $this->assertSame('Laporan kerja', $attendance->keterangan);
            $this->assertSame(1, Absensi::where('member_id', $member->id)->count());
            $data = app(MemberController::class)->absenWfh($member)->getData();
            $this->assertTrue($data['sudahAbsenHariIni']);
            $this->assertSame('17:05:30', $data['absensiHariIni']->jam_pulang);
        }
    }

    public function test_checkout_requires_today_wfh_check_in(): void
    {
        $member = $this->loginMember();
        $url = route('members.absenWfh', $member);

        $this->from($url)->post(route('members.absenWfhPulang', $member))
            ->assertRedirect($url)->assertSessionHasErrors('message');
        $this->assertSame(0, Absensi::count());

        foreach ([
            ['tanggal' => '2026-12-09'],
            ['sumber' => 'api'],
            ['jam_masuk' => null],
            ['jenis' => 'ijin'],
        ] as $attributes) {
            $attendance = $this->attendance($member, $attributes);
            $this->from($url)->post(route('members.absenWfhPulang', $member))
                ->assertRedirect($url)->assertSessionHasErrors('message');
            $this->assertNull($attendance->fresh()->jam_pulang);
            $attendance->forceDelete();
        }
    }

    public function test_duplicate_checkout_preserves_the_first_checkout_time(): void
    {
        $member = $this->loginMember();
        $attendance = $this->attendance($member);
        $this->post(route('members.absenWfhPulang', $member))->assertSessionHas('success');

        Carbon::setTestNow(Carbon::parse('2026-12-10 18:00:00', 'Asia/Jakarta'));
        $this->from(route('members.absenWfh', $member))->post(route('members.absenWfhPulang', $member))
            ->assertSessionHasErrors('message');
        $this->assertSame('17:05:30', $attendance->fresh()->jam_pulang);
        $this->assertSame(1, Absensi::count());
    }

    public function test_checkout_cannot_precede_check_in(): void
    {
        $member = $this->loginMember();
        $attendance = $this->attendance($member, ['jam_masuk' => '18:00:00']);
        $this->from(route('members.absenWfh', $member))->post(route('members.absenWfhPulang', $member))
            ->assertSessionHasErrors('message');
        $this->assertNull($attendance->fresh()->jam_pulang);
    }

    public function test_checkout_rejects_inactive_wfo_and_other_members(): void
    {
        foreach ([['status' => 0], ['tipe_kerja' => 'wfo'], ['jenis' => 'lainnya'], ['user_id' => 999]] as $attributes) {
            $member = $this->loginMember($attributes);
            $attendance = $this->attendance($member);
            $this->post(route('members.absenWfhPulang', $member))->assertForbidden();
            $this->assertNull($attendance->fresh()->jam_pulang);
        }
    }

    public function test_super_can_record_checkout_for_an_active_wfh_member(): void
    {
        $member = $this->loginMember(['user_id' => 999], 'super');
        $attendance = $this->attendance($member);
        $this->post(route('members.absenWfhPulang', $member))->assertSessionHas('success');
        $this->assertSame('17:05:30', $attendance->fresh()->jam_pulang);
    }

    private function loginMember(array $attributes = [], ?string $role = null): Member
    {
        $user = User::create(['name' => 'Member WFH', 'email' => 'wfh@example.test', 'password' => 'secret']);
        $user->setRelation('roles', collect($role ? [new Role(['name' => $role, 'guard_name' => 'web'])] : []));
        $this->actingAs($user);

        return Member::create(array_merge([
            'user_id' => $user->id, 'cabang_id' => 1, 'nama_lengkap' => 'Member WFH',
            'jenis' => 'karyawan', 'tipe_kerja' => 'wfh', 'status' => 1,
        ], $attributes));
    }

    private function attendance(Member $member, array $attributes = []): Absensi
    {
        return Absensi::create(array_merge([
            'member_id' => $member->id, 'tanggal' => '2026-12-10', 'jenis' => 'hadir',
            'sumber' => 'wfh', 'jam_masuk' => '08:10:00', 'keterangan' => 'Laporan kerja',
        ], $attributes));
    }
}
