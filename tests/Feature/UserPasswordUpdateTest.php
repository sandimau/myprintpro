<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureCabangAktif;
use App\Http\Middleware\LoadSistemConfig;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class UserPasswordUpdateTest extends TestCase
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

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->softDeletes();
        });
        require_once base_path('database/migrations/2023_06_27_094613_create_permission_tables.php');
        (new \CreatePermissionTables())->up();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::create(['name' => 'user_access', 'guard_name' => 'web']);
    }

    public function test_super_and_authorized_admin_can_reset_only_the_target_password(): void
    {
        foreach (['super', 'admin'] as $role) {
            $actor = $this->createUser($role);
            $actor->assignRole(Role::findOrCreate($role, 'web'));
            if ($role === 'admin') {
                $actor->givePermissionTo('user_access');
            }
            $target = $this->createUser('target-'.$role);
            $target->setRememberToken('previous-token');
            $target->save();

            $this->actingAs($actor)->patchJson(route('users.password.update', $target), [
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
                'name' => 'Unexpected name',
                'email' => 'unexpected@example.test',
            ])->assertOk()->assertJsonStructure(['message']);

            $target->refresh();
            $this->assertTrue(Hash::check('new-password-123', $target->password));
            $this->assertNotSame('new-password-123', $target->password);
            $this->assertNotSame('previous-token', $target->getRememberToken());
            $this->assertSame('target-'.$role, $target->name);
            $this->assertSame('target-'.$role.'@example.test', $target->email);
            $this->assertTrue(Hash::check('old-password-123', $actor->fresh()->password));
        }
    }

    public function test_unauthorized_users_cannot_reset_passwords(): void
    {
        $target = $this->createUser('target');
        foreach (['staff', 'admin'] as $role) {
            $actor = $this->createUser($role);
            $actor->assignRole(Role::findOrCreate($role, 'web'));
            if ($role === 'staff') {
                $actor->givePermissionTo('user_access');
            }

            $this->actingAs($actor)->patchJson(route('users.password.update', $target), [
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])->assertForbidden();
            $this->assertTrue(Hash::check('old-password-123', $target->fresh()->password));
        }
    }

    public function test_invalid_passwords_are_rejected_without_changing_the_user(): void
    {
        $actor = $this->createUser('super');
        $actor->assignRole(Role::findOrCreate('super', 'web'));
        $target = $this->createUser('target');

        foreach ([['', ''], ['short', 'short'], ['new-password-123', 'different']] as [$password, $confirmation]) {
            $this->actingAs($actor)->patchJson(route('users.password.update', $target), [
                'password' => $password,
                'password_confirmation' => $confirmation,
            ])->assertUnprocessable()->assertJsonValidationErrors('password');
            $this->assertTrue(Hash::check('old-password-123', $target->fresh()->password));
        }
    }

    public function test_guests_cannot_reset_passwords(): void
    {
        $target = $this->createUser('target');

        $this->patchJson(route('users.password.update', $target), [
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertUnauthorized();
        $this->assertTrue(Hash::check('old-password-123', $target->fresh()->password));
    }

    public function test_regular_user_edit_cannot_bypass_password_reset_authorization(): void
    {
        $actor = $this->createUser('admin');
        $target = $this->createUser('target');

        $this->actingAs($actor)->patch(route('users.update', $target), [
            'name' => $target->name,
            'email' => $target->email,
            'password' => 'unauthorized-password',
        ])->assertRedirect(route('users.index'));

        $this->assertTrue(Hash::check('old-password-123', $target->fresh()->password));
    }

    private function createUser(string $name): User
    {
        return User::create([
            'name' => $name,
            'email' => $name.'@example.test',
            'password' => Hash::make('old-password-123'),
        ]);
    }
}
