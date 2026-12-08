<?php
namespace Tests\Unit;
use Tests\TestCase;
use App\Services\Dashboard\KohortBayi\NeonatalService;
use App\Services\Dashboard\KohortBayi\ImmunizationService;
class KohortBayiSmokeTest extends TestCase
{
    public function test_neonatal_boundaries(): void
    {
        $s = new NeonatalService();
        $this->assertSame('birth',$s->classify('2026-01-01','08:00:00','2026-01-01 13:59:59'));
        $this->assertSame('kn1',$s->classify('2026-01-01','08:00:00','2026-01-01 14:00:00'));
        $this->assertNull($s->classify('2026-01-01',null,'2026-01-01 14:00:00'));
        $this->assertSame('kn2',$s->classify('2026-01-01',null,'2026-01-05 12:00:00'));
    }
    public function test_empty_immunization_is_not_complete(): void
    {
        $this->assertSame('0/15 tercatat',(new ImmunizationService())->map([], '2026-01-01','2028-01-01')['idl']);
    }
    public function test_column_count(): void
    {
        $this->assertSame(61,9+4+24+1+count(config('kohort_bayi.vaccine_columns'))+1);
    }
}
