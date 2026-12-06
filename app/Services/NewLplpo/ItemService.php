<?php

namespace App\Services\NewLplpo;

use App\Models\NewLplpo\Item;
use App\Models\NewLplpo\Report;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Models\NewLplpo\StokMinimalObat;
use App\Models\NewLplpo\MasterDataObat;

class ItemService
{


public function find($id)
{
    return Item::with('program')
        ->findOrFail($id);
}
/*
    |--------------------------------------------------------------------------
    | DEFAULT VALUE
    |--------------------------------------------------------------------------
    |
    | Digunakan ketika user memilih obat untuk dimasukkan
    | ke LPLPO baru.
    |
    */

    public function defaultValue($reportId, $kodeObat, $programId)
    {
        $report = Report::findOrFail($reportId);
        $baseline = $report->isReguler()
            ? $this->previousMonthBaseline($report, $kodeObat, $programId)->first()
            : null;

        $values = $this->baselineValues($baseline);
        // Pertahankan kontrak JSON lama (nama kolom DB berbeda).
        $values['stok_awal_program_pkd'] = $values['stok_awal_progam_pkd'];

        $stokMinimal = StokMinimalObat::query()
            ->where('kode_obat', $kodeObat)
            ->where('kodeFaskes', $report->kode_faskes)
            ->where('tahun', $report->tahun)->first();
        $obat = MasterDataObat::where('kode_obat', $kodeObat)->first();

        return array_merge($values, [
            'stok_minimum' => $stokMinimal->stok_minimal ?? 0,
            'stok_optimum' => $stokMinimal->stok_optimum ?? 0,
            'obat_esensial' => $stokMinimal->obat_esensial ?? 'noe',
            'obat_formularium_puskesmas' => $stokMinimal->obat_formularium_puskesmas ?? 'false',
            'obat_napza' => $obat->obat_napza ?? 'tidak',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | LIST ITEM
    |--------------------------------------------------------------------------
    */

    public function listByReport($reportId)
{
    $report = Report::findOrFail($reportId);

    return Item::query()

        ->with([
            'program',
            'obat',
        ])

        ->where('report_id', $reportId)

        ->orderBy('nama_obat')

        ->get()

        ->map(function ($item) use ($report) {

            /*
            |--------------------------------------------------------------------------
            | MASTER OBAT
            |--------------------------------------------------------------------------
            */

            $item->obat_napza =
                optional($item->obat)->obat_napza ?? 'tidak';


            /*
            |--------------------------------------------------------------------------
            | MASTER STOK MINIMAL
            |--------------------------------------------------------------------------
            */

            $stokMinimal = StokMinimalObat::query()

                ->where('kode_obat', $item->kode_obat)

                ->where('kodeFaskes', $report->kode_faskes)

                ->where('tahun', $report->tahun)

                ->first();


            $item->obat_esensial =
                $stokMinimal->obat_esensial ?? 'noe';


            $item->obat_formularium_puskesmas =
                $stokMinimal->obat_formularium_puskesmas ?? 'false';


                       return $item;

        })
       ->sortBy(function ($item) {

    $namaProgram = trim(
        (string) ($item->program?->program_name ?? '')
    );

    $isNonProgram = strcasecmp(
        $namaProgram,
        'Non Program'
    ) === 0;

    return sprintf(
        '%d|%s|%s',
        $isNonProgram ? 0 : 1,
        mb_strtolower($namaProgram),
        mb_strtolower($item->nama_obat)
    );

})
->values();
}


    /*
    |--------------------------------------------------------------------------
    | CREATE ITEM
    |--------------------------------------------------------------------------
    */

    public function create(array $data)
    {
        return DB::transaction(function () use ($data) {

            return Item::create([

                'report_id' =>
                    $data['report_id'],

                'program_id' =>
                    $data['program_id'],

                'program_name' =>
                    $data['program_name'] ?? null,

                'kode_obat' =>
                    $data['kode_obat'],

                'nama_obat' =>
                    $data['nama_obat'],

                'satuan' =>
                    $data['satuan'],

                'stok_awal_progam_pkd' =>
                    $data['stok_awal_progam_pkd'] ?? 0,

                'stok_awal_jkn' =>
                    $data['stok_awal_jkn'] ?? 0,

                'penerimaan_program_pkd' =>
                    $data['penerimaan_program_pkd'] ?? 0,

                'penerimaan_jkn' =>
                    $data['penerimaan_jkn'] ?? 0,

                'persediaan_program_pkd' =>
                    $data['persediaan_program_pkd'] ?? 0,

                'persediaan_jkn' =>
                    $data['persediaan_jkn'] ?? 0,

                'pemakaian_program_pkd' =>
                    $data['pemakaian_program_pkd'] ?? 0,

                'pemakaian_jkn' =>
                    $data['pemakaian_jkn'] ?? 0,

                'item_expired_pkd' =>
                    $data['item_expired_pkd'] ?? 0,

                'item_expired_jkn' =>
                    $data['item_expired_jkn'] ?? 0,

                'stok_akhir_program_pkd' =>
                    $data['stok_akhir_program_pkd'] ?? 0,

                'stok_akhir_jkn' =>
                    $data['stok_akhir_jkn'] ?? 0,

                'stok_minimum' =>
                    $data['stok_minimum'] ?? 0,

                'stok_optimum' =>
                    $data['stok_optimum'] ?? 0,

                'permintaan' =>
                    $data['permintaan'] ?? 0,

                'pemberian_program_pkd' =>
                    $data['pemberian_program_pkd'] ?? 0,

                'pemberian_jkn' =>
                    $data['pemberian_jkn'] ?? 0,

            ]);

        });
    }


    /*
    |--------------------------------------------------------------------------
    | UPDATE ITEM
    |--------------------------------------------------------------------------
    */

   public function update($id, array $data)
{
    $item = Item::findOrFail($id);

    $item->update([

        'program_id' =>
            $data['program_id'] ?? $item->program_id,

        'kode_obat' =>
            $data['kode_obat'] ?? $item->kode_obat,

        'nama_obat' =>
            $data['nama_obat'] ?? $item->nama_obat,

        'satuan' =>
            $data['satuan'] ?? $item->satuan,

        'stok_awal_progam_pkd' =>
            $data['stok_awal_progam_pkd'] ?? $item->stok_awal_progam_pkd,

        'stok_awal_jkn' =>
            $data['stok_awal_jkn'] ?? $item->stok_awal_jkn,

        'penerimaan_program_pkd' =>
            $data['penerimaan_program_pkd'] ?? $item->penerimaan_program_pkd,

        'penerimaan_jkn' =>
            $data['penerimaan_jkn'] ?? $item->penerimaan_jkn,

        'persediaan_program_pkd' =>
            $data['persediaan_program_pkd'] ?? $item->persediaan_program_pkd,

        'persediaan_jkn' =>
            $data['persediaan_jkn'] ?? $item->persediaan_jkn,

        'pemakaian_program_pkd' =>
            $data['pemakaian_program_pkd'] ?? $item->pemakaian_program_pkd,

        'pemakaian_jkn' =>
            $data['pemakaian_jkn'] ?? $item->pemakaian_jkn,

        'item_expired_pkd' =>
            $data['item_expired_pkd'] ?? $item->item_expired_pkd,

        'item_expired_jkn' =>
            $data['item_expired_jkn'] ?? $item->item_expired_jkn,

        'stok_akhir_program_pkd' =>
            $data['stok_akhir_program_pkd'] ?? $item->stok_akhir_program_pkd,

        'stok_akhir_jkn' =>
            $data['stok_akhir_jkn'] ?? $item->stok_akhir_jkn,

        'stok_minimum' =>
            $data['stok_minimum'] ?? $item->stok_minimum,

        'stok_optimum' =>
            $data['stok_optimum'] ?? $item->stok_optimum,

        'permintaan' =>
            $data['permintaan'] ?? $item->permintaan,

        'pemberian_program_pkd' =>
            $data['pemberian_program_pkd'] ?? $item->pemberian_program_pkd,

        'pemberian_jkn' =>
            $data['pemberian_jkn'] ?? $item->pemberian_jkn,
            'is_edit' =>'1'

    ]);

    return $item->fresh();
}

    /*
    |--------------------------------------------------------------------------
    | DELETE ITEM
    |--------------------------------------------------------------------------
    */

    public function delete(Item $item)
    {
        return $item->delete();
    }


    /*
    |--------------------------------------------------------------------------
    | DATATABLE
    |--------------------------------------------------------------------------
    */

    public function datatable($reportId)
    {
        return Item::with('program')

            ->where(
                'report_id',
                $reportId
            )

            ->orderBy(
                'program_id'
            )

            ->orderBy(
                'nama_obat'
            )

            ->get();
    }



    /** Satu baris per program dan obat, mengikuti urutan Rekap FINAL. */
    private function previousMonthBaseline(Report $report, ?string $kodeObat = null, ?int $programId = null)
    {
        $periode = Carbon::create($report->tahun, $report->bulan, 1)->subMonth();

        $ranked = DB::table('new_lplpo_itemlist as i')
            ->join('new_lplpo_reports as r', 'r.id', '=', 'i.report_id')
            ->where('r.kode_faskes', $report->kode_faskes)
            ->where('r.tahun', $periode->year)
            ->where('r.bulan', $periode->month)
            ->where('r.report_status', 'FINAL')
            ->when($kodeObat !== null, fn ($q) => $q->where('i.kode_obat', $kodeObat))
            ->when($programId !== null, fn ($q) => $q->where('i.program_id', $programId))
            ->select('i.*')
            ->selectRaw('ROW_NUMBER() OVER (
                PARTITION BY r.kode_faskes, r.tahun, r.bulan, i.program_id, i.kode_obat
                ORDER BY (r.created_at IS NULL), r.created_at ASC, r.id ASC, i.id ASC
            ) AS row_num')
            ->selectRaw('SUM(COALESCE(i.pemberian_program_pkd, 0)) OVER (
                PARTITION BY r.kode_faskes, r.tahun, r.bulan, i.program_id, i.kode_obat
            ) AS total_pemberian_pkd')
            ->selectRaw('SUM(COALESCE(i.pemberian_jkn, 0)) OVER (
                PARTITION BY r.kode_faskes, r.tahun, r.bulan, i.program_id, i.kode_obat
            ) AS total_pemberian_jkn');

        return DB::query()->fromSub($ranked, 'baseline')
            ->where('row_num', 1)
            ->orderBy('program_id')->orderBy('kode_obat')->get();
    }

    /** Rumus baseline bersama untuk input manual dan copy massal. */
  /**
 * Rumus baseline bersama untuk input manual dan copy massal.
 */
private function baselineValues(?object $source): array
{
    // Stok awal berdasarkan stok akhir bulan sebelumnya.
    $awalPkd = (int) ($source->stok_akhir_program_pkd ?? 0);
    $awalJkn = (int) ($source->stok_akhir_jkn ?? 0);

    // Penerimaan berdasarkan total pemberian bulan sebelumnya.
    $terimaPkd = (int) ($source->total_pemberian_pkd ?? 0);
    $terimaJkn = (int) ($source->total_pemberian_jkn ?? 0);

    // Pemakaian bulan berjalan diinput oleh pengguna.
    $pakaiPkd = 0;
    $pakaiJkn = 0;

    // Expired/Retur bulan berjalan diinput oleh pengguna.
    $expiredPkd = 0;
    $expiredJkn = 0;

    // Perhitungan persediaan.
    $sediaPkd = $awalPkd + $terimaPkd;
    $sediaJkn = $awalJkn + $terimaJkn;

    return [
        'stok_awal_progam_pkd'    => $awalPkd,
        'stok_awal_jkn'           => $awalJkn,

        'penerimaan_program_pkd'  => $terimaPkd,
        'penerimaan_jkn'          => $terimaJkn,

        'persediaan_program_pkd'  => $sediaPkd,
        'persediaan_jkn'          => $sediaJkn,

        'pemakaian_program_pkd'   => $pakaiPkd,
        'pemakaian_jkn'           => $pakaiJkn,

        'item_expired_pkd'        => $expiredPkd,
        'item_expired_jkn'        => $expiredJkn,

        'stok_akhir_program_pkd'  => $sediaPkd - $pakaiPkd - $expiredPkd,
        'stok_akhir_jkn'          => $sediaJkn - $pakaiJkn - $expiredJkn,

        'permintaan'             => 0,
        'pemberian_program_pkd'   => 0,
        'pemberian_jkn'          => 0,
    ];
}

    public function copyPreviousMonthItems($reportId)
    {
        return DB::transaction(function () use ($reportId) {
            // Serialisasi copy untuk header yang sama.
            $report = Report::query()->lockForUpdate()->findOrFail($reportId);
            if (!$report->isReguler() || !in_array($report->report_status, ['DRAFT', 'REJECTED'], true)) {
                return collect();
            }

            $created = collect();
            foreach ($this->previousMonthBaseline($report) as $source) {
                $exists = Item::query()->where('report_id', $report->id)
                    ->where('program_id', $source->program_id)
                    ->where('kode_obat', $source->kode_obat)->exists();
                if ($exists) {
                    continue;
                }

                $stokMinimal = StokMinimalObat::query()
                    ->where('kode_obat', $source->kode_obat)
                    ->where('kodeFaskes', $report->kode_faskes)
                    ->where('tahun', $report->tahun)->first();

                $created->push(Item::create(array_merge(
                    $this->baselineValues($source),
                    [
                        'report_id' => $report->id,
                        'program_id' => $source->program_id,
                        'program_name' => $source->program_name,
                        'kode_obat' => $source->kode_obat,
                        'nama_obat' => $source->nama_obat,
                        'satuan' => $source->satuan,
                        'stok_minimum' => $stokMinimal->stok_minimal ?? 0,
                        'stok_optimum' => $stokMinimal->stok_optimum ?? 0,
                    ]
                )));
            }
            return $created;
        });
    }
}
