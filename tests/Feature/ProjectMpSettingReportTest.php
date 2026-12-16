<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ProjectMpController;
use App\Models\Pemproses;
use App\Models\User;
use App\Services\ProjectMpSettingService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ProjectMpSettingReportTest extends TestCase
{
    public function test_laporan_menampilkan_ringkasan_dan_detail_order_selesai_yang_sama(): void
    {
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        session(['cabang_id' => 2]);

        Schema::create('cabangs', function (Blueprint $table) {
            $table->id();
            $table->string('kode');
        });
        Schema::create('project_mps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cabang_id');
            $table->string('nota')->nullable();
            $table->string('konsumen')->nullable();
            $table->timestamp('created_at');
        });
        Schema::create('produksis', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
        });
        Schema::create('pemproses', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            $table->string('kategori');
        });
        Schema::create('project_mp_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('pemproses_id')->nullable();
            $table->unsignedBigInteger('produksi_id')->nullable();
        });
        require_once database_path('migrations/2023_06_27_094613_create_permission_tables.php');
        (new \CreatePermissionTables())->up();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::table('project_mps')->insert([
            ['id' => 1, 'cabang_id' => 2, 'created_at' => '2026-12-16 00:00:00'],
            ['id' => 2, 'cabang_id' => 2, 'created_at' => '2026-12-14 00:00:00'],
            ['id' => 3, 'cabang_id' => 2, 'created_at' => '2026-12-13 23:59:59'],
            ['id' => 4, 'cabang_id' => 2, 'created_at' => '2026-11-30 23:59:59'],
            ['id' => 5, 'cabang_id' => 2, 'created_at' => '2026-12-16 00:00:00'],
            ['id' => 6, 'cabang_id' => 3, 'created_at' => '2026-12-16 00:00:00'],
            ['id' => 7, 'cabang_id' => 2, 'created_at' => '2026-12-16 00:00:00'],
        ]);
        DB::table('produksis')->insert([
            ['id' => 1, 'nama' => 'Beres'],
            ['id' => 2, 'nama' => 'finish'],
            ['id' => 3, 'nama' => 'Packing'],
            ['id' => 4, 'nama' => 'batal'],
        ]);
        DB::table('pemproses')->insert([
            ['id' => 1, 'nama' => 'Ayu', 'kategori' => 'setting'],
            ['id' => 2, 'nama' => 'Bima', 'kategori' => 'setting'],
            ['id' => 3, 'nama' => 'Citra', 'kategori' => 'utama'],
        ]);
        DB::table('project_mp_details')->insert([
            ['project_id' => 1, 'pemproses_id' => 1, 'produksi_id' => 1],
            ['project_id' => 1, 'pemproses_id' => 1, 'produksi_id' => 2],
            ['project_id' => 1, 'pemproses_id' => 2, 'produksi_id' => 2],
            ['project_id' => 1, 'pemproses_id' => 3, 'produksi_id' => 2],
            ['project_id' => 2, 'pemproses_id' => 1, 'produksi_id' => 2],
            ['project_id' => 2, 'pemproses_id' => 2, 'produksi_id' => 4],
            ['project_id' => 3, 'pemproses_id' => 1, 'produksi_id' => 2],
            ['project_id' => 4, 'pemproses_id' => 2, 'produksi_id' => 2],
            ['project_id' => 5, 'pemproses_id' => 1, 'produksi_id' => 1],
            ['project_id' => 5, 'pemproses_id' => null, 'produksi_id' => 3],
            ['project_id' => 6, 'pemproses_id' => 2, 'produksi_id' => 2],
            ['project_id' => 7, 'pemproses_id' => null, 'produksi_id' => 2],
        ]);

        $user = new User();
        $user->id = 1;
        $this->be($user);
        Gate::define('marketplace_access', fn () => true);

        $controller = app(ProjectMpController::class);
        $settings = app(ProjectMpSettingService::class);
        $data = $controller->laporanSetting($settings)->getData();
        $this->assertEquals([
            ['id' => 1, 'nama' => 'Ayu', 'total' => 4, 'selesai' => 3],
            ['id' => 2, 'nama' => 'Bima', 'total' => 4, 'selesai' => 2],
        ], $data['baris']->map(fn ($row) => (array) $row)->all());
        $this->assertArrayNotHasKey('orders', $data);

        $semua = $controller->laporanSettingOrders($settings)->getData()['orders'];
        $this->assertSame(4, $semua->total());
        $this->assertEquals([1, 2, 3, 4], $semua->pluck('id')->all());
        $this->assertSame(['Ayu, Bima', 'Ayu', 'Ayu', 'Bima'], $semua->pluck('pemproses_setting')->all());

        $bima = Pemproses::findOrFail(2);
        $orders = $controller->laporanSettingOrders($settings, $bima)->getData()['orders'];
        $this->assertSame(2, $orders->total());
        $this->assertEquals([1, 4], $orders->pluck('id')->all());
    }
}
