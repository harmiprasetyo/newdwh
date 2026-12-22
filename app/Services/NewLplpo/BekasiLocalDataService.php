<?php
namespace App\Services\NewLplpo;

use Illuminate\Support\Facades\DB;

class BekasiLocalDataService
{
    public function faskesOptions()
    {
        return DB::table('bekasi_lplpo_faskes')->orderBy('nama_pkm')->orderBy('kode_sarana')
            ->get(['id', 'nama_pkm', 'kode_sarana']);
    }

    public function getData(array $filters): array
    {
        $page = (int) ($filters['page'] ?? 1);
        $limit = (int) ($filters['limit'] ?? 50);
        $query = DB::table('bekasi_lplpo_items as i')
            ->join('bekasi_lplpo_raw as raw', 'raw.id', '=', 'i.raw_id')
            ->join('bekasi_lplpo_reports as r', 'r.id', '=', 'i.report_id')
            ->join('bekasi_lplpo_faskes as f', 'f.id', '=', 'r.faskes_id')
            ->leftJoin('master_faskes as m', function ($join) {
                $join->on('m.kodeFaskes', '=', 'f.kodeMasterFaskes')
                    ->where('m.kodeKabupaten', '=', '3275')->where('m.typeFaskes', '=', 1);
            })
            ->whereBetween('r.tanggal', [$filters['start_date'], $filters['end_date']]);

        if (!empty($filters['faskes_id'])) {
            $query->where('f.id', $filters['faskes_id']);
        }
        switch ($filters['mapping'] ?? '') {
            case 'mapped': $query->whereNotNull('m.kodeFaskes'); break;
            case 'unmapped': $query->whereNull('f.kodeMasterFaskes'); break;
            case 'invalid': $query->whereNotNull('f.kodeMasterFaskes')->whereNull('m.kodeFaskes'); break;
        }
        if (trim($filters['q'] ?? '') !== '') {
            $term = '%' . trim($filters['q']) . '%';
            $query->where(function ($q) use ($term) {
                $q->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(raw.payload, '$.nama_obat')) LIKE ?", [$term])
                  ->orWhereRaw("JSON_UNQUOTE(JSON_EXTRACT(raw.payload, '$.kode_obat_kfa')) LIKE ?", [$term]);
            });
        }
        // Source filter: at least one nonzero quantity; every original row has three source records.
        if (!empty($filters['source'])) {
            $query->whereExists(function ($q) use ($filters) {
                $q->selectRaw('1')->from('bekasi_lplpo_stocks as s')
                    ->join('bekasi_lplpo_sources as src', 'src.id', '=', 's.source_id')
                    ->whereColumn('s.item_id', 'i.id')->where('src.kode', $filters['source'])
                    ->where(function ($v) {
                        $v->where('s.stok_awal', '<>', 0)->orWhere('s.penerimaan', '<>', 0)->orWhere('s.penggunaan', '<>', 0);
                    });
            });
        }
        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / $limit));
        $page = min($page, $lastPage);
        $rows = $query->select('raw.payload', 'raw.id as raw_id', 'raw.first_seen_at', 'raw.last_seen_at',
                'f.kodeMasterFaskes', 'm.kodeFaskes as valid_master', 'm.namaFaskes as master_name')
            ->orderByDesc('r.tanggal')->orderByDesc('i.id')->forPage($page, $limit)->get();
        $data = $rows->map(function ($row) {
            $payload = json_decode($row->payload, true, 512, JSON_THROW_ON_ERROR);
            return array_merge($payload, [
                'raw_id' => $row->raw_id,
                'first_seen_at' => $row->first_seen_at,
                'last_seen_at' => $row->last_seen_at,
                'kodeMasterFaskes' => $row->kodeMasterFaskes,
                'master_name' => $row->master_name,
                'mapping_status' => $row->valid_master !== null ? 'MAPPED' : ($row->kodeMasterFaskes === null ? 'UNMAPPED' : 'INVALID'),
            ]);
        })->all();
        $sync = DB::table('bekasi_lplpo_sync_states')->whereNotNull('completed_at')
            ->orderByDesc('completed_at')->orderByDesc('id')->first(['start_date','end_date','completed_at']);
        return [
            'success' => true, 'data' => $data, 'source' => 'local', 'page' => $page,
            'limit' => $limit, 'total' => $total, 'last_page' => $lastPage,
            'hasNext' => $page < $lastPage, 'start_date' => $filters['start_date'],
            'end_date' => $filters['end_date'], 'last_completed_sync' => $sync,
        ];
    }
}
