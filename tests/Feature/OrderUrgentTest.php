<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\OrderController;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OrderUrgentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');

        Schema::create('pemproses', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
        });
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cabang_id')->nullable();
            $table->unsignedBigInteger('pemproses_id')->nullable();
            $table->boolean('is_urgent')->default(false);
            $table->integer('total')->default(100000);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function test_penanda_urgent_bisa_diubah_tanpa_mengubah_status_atau_total(): void
    {
        DB::table('orders')->insert(['id' => 1, 'cabang_id' => 1, 'pemproses_id' => 5, 'total' => 100000]);
        $order = Order::findOrFail(1);

        $user = new User();
        $user->id = 1;
        $user->setRelation('roles', collect([(object) ['name' => 'super']]));
        $this->actingAs($user);
        Gate::shouldReceive('denies')->with('order_detail_access')->andReturn(false);

        $response = app(OrderController::class)->updateUrgent(Request::create('/', 'PATCH', ['is_urgent' => 1]), $order);
        $this->assertSame(route('order.detail', $order->id), $response->getTargetUrl());
        $this->assertTrue($order->fresh()->is_urgent);

        app(OrderController::class)->updateUrgent(Request::create('/', 'PATCH', ['is_urgent' => 0]), $order);
        $this->assertFalse($order->fresh()->is_urgent);
        $this->assertSame(5, $order->fresh()->pemproses_id);
        $this->assertSame(100000, $order->fresh()->total);
    }
}
