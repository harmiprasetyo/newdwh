<?php
namespace App\Services\NewLplpo;

use Illuminate\Support\Facades\DB;

class BekasiImportMonitoringService
{
    private function table(string $name)
    {
        return DB::table('bekasi_lplpo_'.$name);
    }

    public function summary(): array
    {
        $counts = [];
        foreach (['faskes','satuan','obat','sources','reports','raw','items','stocks'] as $name) {
            $counts[$name] = $this->table($name)->count();
        }
        $mapping = $this->table('faskes as b')->leftJoin('master_faskes as m', function ($join) {
            $join->on('b.kodeMasterFaskes','=','m.kodeFaskes')->where('m.kodeKabupaten','3275')->where('m.typeFaskes',1);
        })->select('b.id','b.mapping_manual','b.kode_sarana','b.nama_pkm','b.kodeMasterFaskes','m.kodeFaskes as valid_code')->orderBy('b.nama_pkm')->get();
        $mapped = $mapping->whereNotNull('valid_code');
        $unmapped = $mapping->whereNull('kodeMasterFaskes');
        $invalid = $mapping->whereNotNull('kodeMasterFaskes')->whereNull('valid_code');
        $state = $this->table('sync_states')->orderByDesc('updated_at')->orderByDesc('id')->first();
        $stats = $this->table('sync_logs')->selectRaw("COUNT(*) AS attempts, COALESCE(SUM(CASE WHEN status = 'success' THEN 1 ELSE 0 END),0) AS success_pages, COALESCE(SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END),0) AS failed_pages, COALESCE(SUM(CASE WHEN status = 'success' THEN `rows` ELSE 0 END),0) AS received")->first();
        $badStocks = $this->table('items as i')->leftJoin('bekasi_lplpo_stocks as s','i.id','=','s.item_id')->select('i.id')->groupBy('i.id')->havingRaw('COUNT(DISTINCT s.source_id) <> 3');
        $missingRaw = $this->table('raw as r')->leftJoin('bekasi_lplpo_items as i','r.id','=','i.raw_id')->whereNull('i.id')->count();
        $orphans = [];
        foreach ([['items','raw_id','raw'],['items','report_id','reports'],['items','obat_id','obat'],['stocks','item_id','items'],['stocks','source_id','sources'],['reports','faskes_id','faskes'],['obat','satuan_id','satuan']] as [$child,$key,$parent]) {
            $orphans[$child.'.'.$key] = $this->table($child.' as c')->leftJoin('bekasi_lplpo_'.$parent.' as p','c.'.$key,'=','p.id')->whereNull('p.id')->count();
        }
        return [
            'counts'=>$counts, 'state'=>$state, 'stats'=>$stats,
            'mapping'=>['mapped'=>$mapped->count(),'unmapped'=>$unmapped->count(),'invalid'=>$invalid->count(),'distinct_master'=>$mapped->pluck('valid_code')->unique()->count(),'coverage'=>$counts['faskes'] ? round(100*$mapped->count()/$counts['faskes'],2) : null,'review'=>$unmapped->concat($invalid)->values(),'manual'=>$mapping->where('mapping_manual',1)->values()],
            'integrity'=>['raw_without_item'=>$missingRaw,'items_without_three_sources'=>DB::query()->fromSub($badStocks,'bad')->count(),'orphan_relations'=>array_sum($orphans),'expected_sources'=>$this->table('sources')->whereIn('kode',['RUTIN','PROGRAM','JKN'])->count() === 3 && $counts['sources'] === 3],
            'config'=>['enabled'=>(bool)config('bekasi_lplpo.enabled'),'mode'=>config('bekasi_lplpo.mode'),'limit'=>config('bekasi_lplpo.limit'),'pages_per_run'=>config('bekasi_lplpo.pages_per_run'),'start_date'=>config('bekasi_lplpo.start_date'),'lookback_days'=>config('bekasi_lplpo.lookback_days'),'timeout'=>config('services.lplpo.timeout',60)],
            'checked_at'=>now()->toDateTimeString(), 'timezone'=>config('app.timezone')
        ];
    }

    public function states(int $page): array
    {
        return $this->table('sync_states')->select('scope','start_date','end_date','next_page','completed_at','updated_at')->orderByDesc('updated_at')->orderByDesc('id')->paginate(15,['*'],'page',$page)->toArray();
    }

    public function logs(array $filters): array
    {
        $query = $this->table('sync_logs')->select('id','scope','page','status','rows','created_at');
        foreach (['scope','status'] as $key) {
            if (!empty($filters[$key])) $query->where($key,$filters[$key]);
        }
        if (!empty($filters['from'])) $query->where('created_at','>=',$filters['from'].' 00:00:00');
        if (!empty($filters['to'])) $query->where('created_at','<=',$filters['to'].' 23:59:59');
        return $query->orderByDesc('id')->paginate(25,['*'],'page',$filters['page'] ?? 1)->toArray();
    }
}
