<?php

namespace Tests\Unit;

use App\Services\NewLplpo\BekasiReportingAccess as Access;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class BekasiReportingAccessTest extends TestCase
{
    private function catalog()
    {
        return collect([
            '32750200019'=>(object)['kodeFaskes'=>'32750200019','namaFaskes'=>'JAKA MULYA'],
            '32750200028'=>(object)['kodeFaskes'=>'32750200028','namaFaskes'=>'SEROJA'],
        ]);
    }

    public function test_faskes_cannot_expand_scope_by_omitting_filter(): void
    {
        foreach ([3,5] as $role) {
            $scope=Access::resolve($role,'32','3275','32750200019',null,$this->catalog());
            self::assertSame('32750200019',$scope['selected']);
            self::assertCount(1,$scope['masters']);
            self::assertTrue($scope['locked']);
        }
    }

    public function test_other_puskesmas_is_forbidden(): void
    {
        $this->expectException(HttpException::class);
        Access::resolve(5,'32','3275','32750200019','32750200028',$this->catalog());
    }

    public function test_missing_assignment_is_forbidden(): void
    {
        $this->expectException(HttpException::class);
        Access::resolve(3,'32','3275','',null,$this->catalog());
    }

    public function test_dinkes_bekasi_and_admin_can_see_two_catalog_entries(): void
    {
        self::assertCount(2,Access::resolve(2,'32','3275','',null,$this->catalog())['masters']);
        self::assertCount(2,Access::resolve(1,'','','',null,$this->catalog())['masters']);
    }

    public function test_other_dinkes_city_is_forbidden(): void
    {
        $this->expectException(HttpException::class);
        Access::resolve(2,'32','3276','',null,$this->catalog());
    }

    public function test_dinkes_without_city_is_forbidden(): void
    {
        $this->expectException(HttpException::class);
        Access::resolve(2,'32','','',null,$this->catalog());
    }

    public function test_dinkes_with_conflicting_province_is_forbidden(): void
    {
        $this->expectException(HttpException::class);
        Access::resolve(2,'31','3275','',null,$this->catalog());
    }

    public function test_valid_faskes_with_conflicting_city_is_forbidden(): void
    {
        $this->expectException(HttpException::class);
        Access::resolve(5,'32','3276','32750200019',null,$this->catalog());
    }

    public function test_unsupported_role_is_forbidden(): void
    {
        $this->expectException(HttpException::class);
        Access::resolve(4,'32','3275','32750200019',null,$this->catalog());
    }
}
