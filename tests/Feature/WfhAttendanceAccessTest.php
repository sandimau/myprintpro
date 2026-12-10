<?php

namespace Tests\Feature;

use App\Http\Middleware\RestrictKontenRole;
use App\Models\Member;
use App\Models\User;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class WfhAttendanceAccessTest extends TestCase
{
    public function test_konten_can_open_and_submit_their_own_wfh_attendance(): void
    {
        foreach (['GET', 'POST', 'PULANG'] as $method) {
            foreach (['karyawan', 'freelance'] as $jenis) {
                $response = $this->accessAttendance($method, ['jenis' => $jenis]);

                $this->assertSame(200, $response->getStatusCode());
            }
        }
    }

    public function test_konten_cannot_access_other_or_ineligible_members_attendance(): void
    {
        $invalidMembers = [
            ['user_id' => 20],
            ['tipe_kerja' => 'wfo'],
            ['status' => 0],
            ['jenis' => 'lainnya'],
            ['jenis' => 'freelance', 'user_id' => 20],
            ['jenis' => 'freelance', 'status' => 0],
            ['jenis' => 'freelance', 'tipe_kerja' => 'wfo'],
        ];

        foreach (['GET', 'POST', 'PULANG'] as $method) {
            foreach ($invalidMembers as $attributes) {
                try {
                    $this->accessAttendance($method, $attributes);
                    $this->fail('Akses absensi seharusnya ditolak.');
                } catch (HttpException $exception) {
                    $this->assertSame(403, $exception->getStatusCode());
                }
            }
        }
    }

    private function accessAttendance(string $method, array $attributes): Response
    {
        $user = new User;
        $user->id = 10;
        $user->setRelation('roles', collect([new Role(['name' => 'konten', 'guard_name' => 'web'])]));
        $this->actingAs($user);

        $member = new Member(array_merge([
            'id' => 1,
            'user_id' => 10,
            'jenis' => 'karyawan',
            'status' => 1,
            'tipe_kerja' => 'wfh',
        ], $attributes));

        $request = $method === 'PULANG'
            ? Request::create('/admin/members/1/absenWfh/pulang', 'POST')
            : Request::create('/admin/members/1/absenWfh', $method);
        $request->setUserResolver(fn () => $user);
        $route = app('router')->getRoutes()->match($request);
        $route->bind($request);
        $route->setParameter('member', $member);
        $request->setRouteResolver(fn () => $route);

        return app(RestrictKontenRole::class)->handle($request, fn () => new Response('OK'));
    }
}
