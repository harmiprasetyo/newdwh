<?php

namespace Tests\Unit;

use App\Services\NewLplpo\BekasiMonthlyQuantityService as Service;
use App\Services\NewLplpo\BekasiReportingDashboardService;
use App\Services\NewLplpo\BekasiEffectiveAuditService;
use PHPUnit\Framework\TestCase;

final class BekasiMonthlyQuantityTest extends TestCase
{
    private function service(): Service
    {
        return new Service(new BekasiReportingDashboardService(new BekasiEffectiveAuditService()));
    }

    private function row(string $master, int $drug, string $unit = 'Tablet'): array
    {
        $q = ['stok_optimum'=>'10.0000','permintaan'=>'20.0000'];
        foreach (['rutin','program','jkn'] as $src) {
            $q['stok_awal_'.$src] = '100.0000';
            $q[$src === 'rutin' ? 'penerimaan_rutin_pkd' : 'penerimaan_'.$src] = '10.0000';
            $q['penggunaan_'.$src] = '30.0000';
            $q['sisa_'.$src] = '80.0000';
        }
        return [
            'master'=>$master,'nama_pkm'=>'PKM '.$master,'mapping_ok'=>true,'preview'=>true,
            'obat_id'=>$drug,'nama_obat'=>'Drug '.$drug,'satuan'=>$unit,'kode_kfa'=>'KFA'.$drug,
            'tanggal'=>'2026-12-01','nomor_lplpo'=>'TEST','expired_date'=>'2028-01-01',
            'quantities'=>$q,
        ];
    }

    public function test_scope_and_monthly_duplicate_blocking(): void
    {
        $s = $this->service();
        $a = $this->row('A',1);
        $duplicate = $a;
        $duplicate['nomor_lplpo']='OTHER';
        $b = $this->row('B',2);
        $c = $this->row('A',3);
        $d = $this->row('A',4);
        $d['mapping_ok'] = false;
        $groups = $s->monthlyRows([$a,$duplicate,$b,$c,$d], ['A']);
        self::assertCount(2,$groups);
        $byDrug = array_column($groups,null,'obat_id');
        self::assertFalse($byDrug[1]['preview']);
        self::assertNull($byDrug[1]['values']['ALL']['used']);
        self::assertNull($byDrug[1]['permintaan']);
        self::assertTrue($byDrug[3]['preview']);
        self::assertSame('90.0000',$byDrug[3]['values']['ALL']['used']);
        self::assertSame('110.0000',$byDrug[3]['values']['RUTIN']['available']);
        self::assertSame('240.0000',$byDrug[3]['values']['ALL']['closing']);
    }

    public function test_analytics_is_unit_scoped_and_excludes_unknown(): void
    {
        $s=$this->service();
        $unknown=$this->row('A',2);
        $unknown['quantities']['penggunaan_program']=null;
        $rows=$s->monthlyRows([$this->row('A',1),$this->row('B',1),$unknown,$this->row('A',3,'Vial')],['A','B']);
        $a=$s->analytics($rows,'Tablet','ALL');
        self::assertSame('180.0000',$a['totals']['used']);
        self::assertSame(2,$a['counts']['used']);
        self::assertSame(3,$a['rows_count']);
        self::assertCount(1,$a['top']['used']);
        self::assertSame(1,$a['top']['used'][0]['id']);
    }
}
