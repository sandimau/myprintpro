<?php

namespace Tests\Feature;

use App\Models\ProjectMp;
use App\Models\User;
use App\Http\Controllers\Admin\ProjectMpController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProjectMpUrgentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        $this->withoutMiddleware();

        Schema::create('pemproses', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
        });
        Schema::create('project_mps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cabang_id')->nullable();
            $table->unsignedBigInteger('pemproses_id')->nullable();
            $table->boolean('is_urgent')->default(false);
            $table->timestamps();
        });
    }

    public function test_urgent_bisa_ditandai_dan_dihapus_tanpa_mengubah_status(): void
    {
        $project = ProjectMp::create(['cabang_id' => 1, 'pemproses_id' => 5]);

        $user = new User();
        $user->id = 1;
        $user->setRelation('roles', collect([(object) ['name' => 'super']]));
        $this->actingAs($user);
        Gate::shouldReceive('denies')->with('marketplace_access')->andReturn(false);

        $response = app(ProjectMpController::class)->updateUrgent(Request::create('/', 'PATCH', ['is_urgent' => 1]), $project);
        $this->assertSame(route('projectmp.detail', $project->id), $response->getTargetUrl());
        $this->assertTrue($project->fresh()->is_urgent);

        $response = app(ProjectMpController::class)->updateUrgent(Request::create('/', 'PATCH', ['is_urgent' => 0]), $project);
        $this->assertSame(route('projectmp.detail', $project->id), $response->getTargetUrl());
        $this->assertFalse($project->fresh()->is_urgent);
        $this->assertSame(5, $project->fresh()->pemproses_id);
    }
}
