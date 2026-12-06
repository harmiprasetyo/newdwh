<?php

namespace App\Http\Controllers\NewLplpo;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Exports\NewLplpo\LplpoRekapExport;
use App\Models\Master\MasterFaskes;
use App\Models\NewLplpo\StokMinimalObat;
use Barryvdh\DomPDF\Facade\Pdf;
use Maatwebsite\Excel\Facades\Excel;

class LplpoRekapController extends Controller
{

private function buildRekapData(Request $request): array
{
    $user = auth()->user();

    $groupId = (int) $user->groupid;

    $bulanMulai = (int) $request->input(
        'bulan_mulai',
        now()->month
    );

    $tahunMulai = (int) $request->input(
        'tahun_mulai',
        now()->year
    );

    $bulanSampai = (int) $request->input(
        'bulan_sampai',
        now()->month
    );

    $tahunSampai = (int) $request->input(
        'tahun_sampai',
        now()->year
    );

    if (
        $bulanMulai < 1 ||
        $bulanMulai > 12 ||
        $bulanSampai < 1 ||
        $bulanSampai > 12
    ) {
        abort(422, 'Bulan periode tidak valid.');
    }

    if (
        $tahunMulai < 2000 ||
        $tahunMulai > 2100 ||
        $tahunSampai < 2000 ||
        $tahunSampai > 2100
    ) {
        abort(422, 'Tahun periode tidak valid.');
    }

    $periodeMulai =
        ($tahunMulai * 100) + $bulanMulai;

    $periodeSampai =
        ($tahunSampai * 100) + $bulanSampai;

    if ($periodeMulai > $periodeSampai) {
        abort(
            422,
            'Periode mulai tidak boleh lebih besar dari periode sampai.'
        );
    }

    if (!in_array($groupId, [2, 3, 5])) {
        abort(
            403,
            'Anda tidak memiliki akses ke halaman rekap LPLPO.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | BASE QUERY REPORT
    |--------------------------------------------------------------------------
    */

    $reportQuery = DB::table('new_lplpo_reports as r')
        ->leftJoin(
            'master_faskes as f',
            'f.kodeFaskes',
            '=',
            'r.kode_faskes'
        )
        ->where(
            'r.report_status',
            'FINAL'
        );

    /*
    |--------------------------------------------------------------------------
    | FILTER PERIODE
    |--------------------------------------------------------------------------
    */

    $reportQuery->where(function ($query) use (
        $tahunMulai,
        $bulanMulai,
        $tahunSampai,
        $bulanSampai
    ) {

        if ($tahunMulai === $tahunSampai) {

            $query
                ->where(
                    'r.tahun',
                    $tahunMulai
                )
                ->whereBetween(
                    'r.bulan',
                    [
                        $bulanMulai,
                        $bulanSampai
                    ]
                );

            return;
        }

        $query->where(function ($q) use (
            $tahunMulai,
            $bulanMulai
        ) {

            $q->where(
                'r.tahun',
                $tahunMulai
            )->where(
                'r.bulan',
                '>=',
                $bulanMulai
            );
        });

        if (($tahunSampai - $tahunMulai) > 1) {

            $query->orWhereBetween(
                'r.tahun',
                [
                    $tahunMulai + 1,
                    $tahunSampai - 1
                ]
            );
        }

        $query->orWhere(function ($q) use (
            $tahunSampai,
            $bulanSampai
        ) {

            $q->where(
                'r.tahun',
                $tahunSampai
            )->where(
                'r.bulan',
                '<=',
                $bulanSampai
            );
        });
    });

    /*
    |--------------------------------------------------------------------------
    | FILTER GROUP
    |--------------------------------------------------------------------------
    */

    if ($groupId === 2) {

        $reportQuery->where(
            'f.kodeKabupaten',
            $user->kodeKota
        );

        if ($request->filled('kode_faskes')) {

            $reportQuery->where(
                'r.kode_faskes',
                $request->kode_faskes
            );
        }

    } elseif (
        $groupId === 3 ||
        $groupId === 5
    ) {

        $reportQuery->where(
            'r.kode_faskes',
            $user->kodeFaskes
        );
    }

    /*
    |--------------------------------------------------------------------------
    | REPORT ID
    |--------------------------------------------------------------------------
    */

    $reportIds = (clone $reportQuery)
        ->pluck('r.id')->unique()->values();

    /*
    |--------------------------------------------------------------------------
    | HEADER
    |--------------------------------------------------------------------------
    */

    $header = (clone $reportQuery)
        ->select(
            'r.kode_faskes',
            'r.nama_faskes'
        )
        ->distinct()
        ->orderBy(
            'r.nama_faskes'
        )
        ->get();

    /*
    |--------------------------------------------------------------------------
    | ITEM
    |--------------------------------------------------------------------------
    */

    $items = collect();

    if ($reportIds->isNotEmpty()) {

        $stokMinimal = DB::table(
            'master_stokminimal_obat'
        )
            ->select(
                'kode_obat',
                'kodeFaskes',
                'tahun',
                DB::raw(
                    'MAX(obat_esensial) as obat_esensial'
                ),
                DB::raw(
                    'MAX(obat_formularium_puskesmas)
                     as obat_formularium_puskesmas'
                )
            )
            ->groupBy(
                'kode_obat',
                'kodeFaskes',
                'tahun'
            );

        // Ranking sebelum join master agar ranking tidak terpengaruh metadata.
        $ranked = DB::table('new_lplpo_itemlist as i')
            ->join('new_lplpo_reports as r', 'r.id', '=', 'i.report_id')
            ->whereIn('i.report_id', $reportIds)
            ->select('i.*', 'r.kode_faskes', 'r.tahun', 'r.bulan')
            ->selectRaw('ROW_NUMBER() OVER (
                PARTITION BY r.kode_faskes, r.tahun, r.bulan,
                    i.program_id, i.kode_obat
                ORDER BY (r.created_at IS NULL), r.created_at ASC,
                    r.id ASC, i.id ASC
            ) AS row_num');

        // Satu baris per faskes, bulan, program dan obat.
        $monthly = DB::query()->fromSub($ranked, 'x')
            ->select('x.kode_faskes', 'x.tahun', 'x.bulan',
                'x.program_id', 'x.kode_obat')
            ->groupBy('x.kode_faskes', 'x.tahun', 'x.bulan',
                'x.program_id', 'x.kode_obat');

        foreach (['program_name', 'nama_obat', 'satuan'] as $column) {
            $monthly->selectRaw("MAX(CASE WHEN x.row_num = 1 THEN x.{$column} END) AS {$column}");
        }

        $stockColumns = [
            'stok_awal_progam_pkd' => 'stok_awal_program_pkd',
            'stok_awal_jkn' => 'stok_awal_jkn',
            'penerimaan_program_pkd' => 'penerimaan_program_pkd',
            'penerimaan_jkn' => 'penerimaan_jkn',
            'persediaan_program_pkd' => 'persediaan_program_pkd',
            'persediaan_jkn' => 'persediaan_jkn',
            'pemakaian_program_pkd' => 'pemakaian_program_pkd',
            'pemakaian_jkn' => 'pemakaian_jkn',
            'item_expired_pkd' => 'item_expired_pkd',
            'item_expired_jkn' => 'item_expired_jkn',
            'stok_akhir_program_pkd' => 'stok_akhir_program_pkd',
            'stok_akhir_jkn' => 'stok_akhir_jkn',
        ];
        $flowColumns = ['permintaan', 'pemberian_program_pkd', 'pemberian_jkn'];

        foreach ($stockColumns as $source => $alias) {
            $monthly->selectRaw("SUM(CASE WHEN x.row_num = 1 THEN COALESCE(x.{$source}, 0) ELSE 0 END) AS {$alias}");
        }
        foreach ($flowColumns as $column) {
            $monthly->selectRaw("SUM(COALESCE(x.{$column}, 0)) AS {$column}");
        }

        // Pertahankan agregasi antarbulan dan antarfaskes seperti existing.
        $itemsQuery = DB::query()->fromSub($monthly, 'm')
            ->leftJoin('new_lplpo_program_list as p', 'p.id', '=', 'm.program_id')
            ->leftJoin('master_obat as mo', 'mo.kode_obat', '=', 'm.kode_obat')
            ->leftJoinSub($stokMinimal, 'ms', function ($join) {
                $join->on('ms.kode_obat', '=', 'm.kode_obat')
                    ->on('ms.kodeFaskes', '=', 'm.kode_faskes')
                    ->on('ms.tahun', '=', 'm.tahun');
            })
            ->select('m.program_id', 'm.kode_obat', 'm.nama_obat', 'm.satuan')
            ->selectRaw("COALESCE(p.program_name, m.program_name, 'Non Program') AS program_name")
            ->selectRaw("COALESCE(mo.obat_napza, 'tidak') AS obat_napza")
            ->selectRaw("COALESCE(ms.obat_esensial, 'noe') AS obat_esensial")
            ->selectRaw("COALESCE(ms.obat_formularium_puskesmas, 'false') AS obat_formularium_puskesmas")
            ->groupBy('m.program_id', 'p.program_name', 'm.program_name',
                'm.kode_obat', 'm.nama_obat', 'm.satuan', 'mo.obat_napza',
                'ms.obat_esensial', 'ms.obat_formularium_puskesmas');

        foreach (array_merge(array_values($stockColumns), $flowColumns) as $column) {
            $itemsQuery->selectRaw("SUM(m.{$column}) AS {$column}");
        }

        $items = $itemsQuery
            ->orderByRaw("CASE WHEN m.program_id = 1 OR LOWER(TRIM(COALESCE(p.program_name, m.program_name, 'Non Program'))) = 'non program' THEN 0 ELSE 1 END")
            ->orderBy('program_name')
            ->orderBy('m.nama_obat')
            ->get();
    }

    return [
        'groupId'       => $groupId,
        'bulanMulai'    => $bulanMulai,
        'tahunMulai'    => $tahunMulai,
        'bulanSampai'   => $bulanSampai,
        'tahunSampai'   => $tahunSampai,
        'reportIds'     => $reportIds,
        'header'        => $header,
        'items'         => $items,
    ];
}

/**
     * ==========================================================
     * INDEX
     * ==========================================================
     */
    public function index(Request $request)
    {
        $user = auth()->user();

        $groupId = (int) $user->groupid;

        /*
        |--------------------------------------------------------------------------
        | DEFAULT PERIODE
        |--------------------------------------------------------------------------
        */

        $bulanMulai = (int) $request->input(
            'bulan_mulai',
            now()->month
        );

        $tahunMulai = (int) $request->input(
            'tahun_mulai',
            now()->year
        );

        $bulanSampai = (int) $request->input(
            'bulan_sampai',
            now()->month
        );

        $tahunSampai = (int) $request->input(
            'tahun_sampai',
            now()->year
        );


        /*
        |--------------------------------------------------------------------------
        | VALIDASI BULAN
        |--------------------------------------------------------------------------
        */

        if (
            $bulanMulai < 1 ||
            $bulanMulai > 12 ||
            $bulanSampai < 1 ||
            $bulanSampai > 12
        ) {
            abort(
                422,
                'Bulan periode tidak valid.'
            );
        }


        /*
        |--------------------------------------------------------------------------
        | VALIDASI TAHUN
        |--------------------------------------------------------------------------
        */

        if (
            $tahunMulai < 2000 ||
            $tahunMulai > 2100 ||
            $tahunSampai < 2000 ||
            $tahunSampai > 2100
        ) {
            abort(
                422,
                'Tahun periode tidak valid.'
            );
        }


        /*
        |--------------------------------------------------------------------------
        | VALIDASI PERIODE
        |--------------------------------------------------------------------------
        */

        $periodeMulai =
            ($tahunMulai * 100) + $bulanMulai;

        $periodeSampai =
            ($tahunSampai * 100) + $bulanSampai;

        if ($periodeMulai > $periodeSampai) {

            abort(
                422,
                'Periode mulai tidak boleh lebih besar dari periode sampai.'
            );
        }


        /*
        |--------------------------------------------------------------------------
        | VALIDASI GROUP
        |--------------------------------------------------------------------------
        */

        if (!in_array($groupId, [2, 3, 5])) {

            abort(
                403,
                'Anda tidak memiliki akses ke halaman rekap LPLPO.'
            );
        }


        /*
        |--------------------------------------------------------------------------
        | DATA FASKES
        |--------------------------------------------------------------------------
        */

        $faskes = collect();


        if ($groupId === 2) {

            $faskes = DB::table('master_faskes')
                ->where(
                    'kodeKabupaten',
                    $user->kodeKota
                )
                ->orderBy('namaFaskes')
                ->get([
                    'kodeFaskes',
                    'namaFaskes'
                ]);
        }


        /*
        |--------------------------------------------------------------------------
        | VIEW
        |--------------------------------------------------------------------------
        */

        return view(
            'newlplpo.rekap.index',
            compact(
                'groupId',
                'bulanMulai',
                'tahunMulai',
                'bulanSampai',
                'tahunSampai',
                'faskes'
            )
        );
    }


    /**
     * ==========================================================
     * DATA REKAP
     * ==========================================================
     */
    public function data(Request $request)
{
    try {

        $data = $this->buildRekapData($request);

        return response()->json([

            'success' => true,

            'bulan_mulai' =>
                $data['bulanMulai'],

            'tahun_mulai' =>
                $data['tahunMulai'],

            'bulan_sampai' =>
                $data['bulanSampai'],

            'tahun_sampai' =>
                $data['tahunSampai'],

            'periode' =>
                sprintf(
                    '%02d/%04d - %02d/%04d',
                    $data['bulanMulai'],
                    $data['tahunMulai'],
                    $data['bulanSampai'],
                    $data['tahunSampai']
                ),

            'group_id' =>
                $data['groupId'],

            'header' =>
                $data['header'],

            'jumlah_laporan' =>
                $data['reportIds']->count(),

            'jumlah_item' =>
                $data['items']->count(),

            'items' =>
                $data['items'],
        ]);

    } catch (\Throwable $e) {

        return response()->json([

            'success' => false,

            'message' =>
                $e->getMessage(),

        ], $e->getCode() >= 400 &&
           $e->getCode() < 600
            ? $e->getCode()
            : 500);
    }
}


public function exportExcel(Request $request)
{
    $data = $this->buildRekapData($request);

    $filename = sprintf(
        'Rekap-LPLPO-%02d-%04d-sd-%02d-%04d.xlsx',
        $data['bulanMulai'],
        $data['tahunMulai'],
        $data['bulanSampai'],
        $data['tahunSampai']
    );

    return Excel::download(
        new LplpoRekapExport(
            $data['items'],
            $data['bulanMulai'],
            $data['tahunMulai'],
            $data['bulanSampai'],
            $data['tahunSampai']
        ),
        $filename
    );
}

public function exportPdf(Request $request)
{
    $data = $this->buildRekapData($request);

    $pdf = Pdf::loadView(
        'newlplpo.rekap.pdf',
        [
            'items' => $data['items'],
            'header' => $data['header'],
            'bulanMulai' => $data['bulanMulai'],
            'tahunMulai' => $data['tahunMulai'],
            'bulanSampai' => $data['bulanSampai'],
            'tahunSampai' => $data['tahunSampai'],
        ]
    )->setPaper(
        'a4',
        'landscape'
    );

    $filename = sprintf(
        'Rekap-LPLPO-%02d-%04d-sd-%02d-%04d.pdf',
        $data['bulanMulai'],
        $data['tahunMulai'],
        $data['bulanSampai'],
        $data['tahunSampai']
    );

    return $pdf->download($filename);
}
}
