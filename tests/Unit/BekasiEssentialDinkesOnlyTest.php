<?php

namespace Tests\Unit;

use App\Http\Middleware\BekasiEssentialDinkesOnly;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class BekasiEssentialDinkesOnlyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'bekasi_reporting.user_fields.city' => 'kodeKota',
            'bekasi_reporting.user_fields.province' => 'kodePropinsi',
        ]);
    }

    public function test_only_admin_and_bekasi_dinkes_pass(): void
    {
        foreach ([1, 2, 3, 4, 5, 6] as $group) {
            $user = (object) [
                'groupid' => $group,
                'kodeKota' => '3275',
                'kodePropinsi' => '32',
            ];

            self::assertSame(
                in_array($group, [1, 2], true),
                BekasiEssentialDinkesOnly::allows($user)
            );
        }

        // Administrator tidak harus memiliki penugasan wilayah.
        self::assertTrue(BekasiEssentialDinkesOnly::allows((object) ['groupid' => 1]));
        self::assertTrue(BekasiEssentialDinkesOnly::allows((object) [
            'groupid' => '1', 'kodeKota' => '3201', 'kodePropinsi' => '32',
        ]));

        self::assertFalse(BekasiEssentialDinkesOnly::allows(null));
        self::assertFalse(BekasiEssentialDinkesOnly::allows((object) [
            'groupid' => 2, 'kodeKota' => '3201', 'kodePropinsi' => '32',
        ]));
        self::assertFalse(BekasiEssentialDinkesOnly::allows((object) [
            'groupid' => 2, 'kodeKota' => '3275', 'kodePropinsi' => '31',
        ]));
        self::assertFalse(BekasiEssentialDinkesOnly::allows((object) ['groupid' => 2]));
    }

    public function test_admin_and_bekasi_dinkes_reach_handler(): void
    {
        foreach ([
            (object) ['groupid' => 1],
            (object) ['groupid' => 2, 'kodeKota' => '3275', 'kodePropinsi' => '32'],
        ] as $user) {
            $request = Request::create('/newlplpo/bekasi/stok-esensial', 'POST');
            $request->setUserResolver(fn () => $user);

            $result = (new BekasiEssentialDinkesOnly())->handle(
                $request,
                fn () => 'HANDLER_REACHED'
            );

            self::assertSame('HANDLER_REACHED', $result);
        }
    }

    public function test_unauthorized_groups_are_blocked_before_handler(): void
    {
        $users = array_map(
            fn ($group) => (object) [
                'groupid' => $group, 'kodeKota' => '3275', 'kodePropinsi' => '32',
            ],
            [3, 4, 5, 6]
        );

        $users[] = (object) ['groupid' => 2, 'kodeKota' => '3201', 'kodePropinsi' => '32'];
        $users[] = (object) ['groupid' => 2];
        $users[] = null;

        foreach ($users as $user) {
            $request = Request::create('/newlplpo/bekasi/stok-esensial', 'POST');
            $request->setUserResolver(fn () => $user);
            try {
                (new BekasiEssentialDinkesOnly())->handle($request, function () {
                    self::fail('Handler tidak boleh dijalankan.');
                });
                self::fail('Akses seharusnya ditolak.');
            } catch (HttpExceptionInterface $e) {
                self::assertSame(403, $e->getStatusCode());
            }
        }
    }
}
