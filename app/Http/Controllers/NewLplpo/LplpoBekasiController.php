<?php

namespace App\Http\Controllers\NewLplpo;

use App\Http\Controllers\Controller;
use App\Services\NewLplpo\BekasiLocalDataService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;


class LplpoBekasiController extends Controller
{
    protected BekasiLocalDataService $lplpoService;

    public function __construct(
        BekasiLocalDataService $lplpoService
    ) {
        $this->lplpoService = $lplpoService;
    }


    private function getLplpoRekap(
    string $startDate,
    string $endDate
) {
    $limit = 100;

    $page = 1;

    $allData = collect();

    do {

        $response = Http::withHeaders([
            'X-API-KEY' => config('services.lplpo.api_key'),
            'Cookie' => config('services.lplpo.cookie'),
        ])
        ->timeout(120)
        ->get(
            config('services.lplpo.url'),
            [
                'limit' => $limit,
                'page' => $page,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ]
        );


        if (!$response->successful()) {

            throw new \Exception(
                'API LPLPO mengembalikan HTTP ' .
                $response->status()
            );
        }


        $json = $response->json();


        /*
        |--------------------------------------------------------------------------
        | API saat ini mengembalikan object:
        |
        | {
        |   "0": {...},
        |   "1": {...}
        | }
        |
        |--------------------------------------------------------------------------
        */

        $data = collect(
            array_values(
                $json
            )
        );


        if ($data->isEmpty()) {
            break;
        }


        $allData = $allData->merge(
            $data
        );


        /*
        |--------------------------------------------------------------------------
        | Jika jumlah data < limit berarti halaman terakhir
        |--------------------------------------------------------------------------
        */

        if ($data->count() < $limit) {
            break;
        }


        $page++;

    } while (true);


    /*
    |--------------------------------------------------------------------------
    | GROUP BY
    |
    | nama_pkm
    | kode_obat_kfa
    |--------------------------------------------------------------------------
    */

    return $allData
    ->groupBy(function ($row) {

        return implode('|', [
            $row['smiley_kode_sarana'] ?? '',
            $row['nama_pkm'] ?? '',
            $row['kode_obat_kfa'] ?? '',
        ]);

    })
    ->map(function ($rows) {

        $first = $rows->first();


        /*
        |--------------------------------------------------------------------------
        | STOK AWAL
        |--------------------------------------------------------------------------
        */

        $stokAwalRutin = $rows->sum(
            fn ($row) =>
                (float) ($row['stok_awal_rutin'] ?? 0)
        );

        $stokAwalProgram = $rows->sum(
            fn ($row) =>
                (float) ($row['stok_awal_program'] ?? 0)
        );

        $stokAwalJkn = $rows->sum(
            fn ($row) =>
                (float) ($row['stok_awal_jkn'] ?? 0)
        );


        /*
        |--------------------------------------------------------------------------
        | PENERIMAAN
        |--------------------------------------------------------------------------
        */

        $penerimaanRutin = $rows->sum(
            fn ($row) =>
                (float) ($row['penerimaan_rutin_pkd'] ?? 0)
        );

        $penerimaanProgram = $rows->sum(
            fn ($row) =>
                (float) ($row['penerimaan_program'] ?? 0)
        );

        $penerimaanJkn = $rows->sum(
            fn ($row) =>
                (float) ($row['penerimaan_jkn'] ?? 0)
        );


        /*
        |--------------------------------------------------------------------------
        | PENGGUNAAN
        |--------------------------------------------------------------------------
        */

        $penggunaanRutin = $rows->sum(
            fn ($row) =>
                (float) ($row['penggunaan_rutin'] ?? 0)
        );

        $penggunaanProgram = $rows->sum(
            fn ($row) =>
                (float) ($row['penggunaan_program'] ?? 0)
        );

        $penggunaanJkn = $rows->sum(
            fn ($row) =>
                (float) ($row['penggunaan_jkn'] ?? 0)
        );


        /*
        |--------------------------------------------------------------------------
        | STOK AKHIR
        |--------------------------------------------------------------------------
        */

        $stokAkhirRutin =
            $stokAwalRutin
            + $penerimaanRutin
            - $penggunaanRutin;


        $stokAkhirProgram =
            $stokAwalProgram
            + $penerimaanProgram
            - $penggunaanProgram;


        $stokAkhirJkn =
            $stokAwalJkn
            + $penerimaanJkn
            - $penggunaanJkn;


        $stokAkhir =
            $stokAkhirRutin
            + $stokAkhirProgram
            + $stokAkhirJkn;


        return [

            /*
            |--------------------------------------------------------------------------
            | IDENTITAS
            |--------------------------------------------------------------------------
            */

            'smiley_kode_sarana' =>
                $first['smiley_kode_sarana'] ?? null,

            'smiley_nama_fasyankes' =>
                $first['smiley_nama_fasyankes'] ?? null,

            'nama_pkm' =>
                $first['nama_pkm'] ?? null,

            'kode_obat_kfa' =>
                $first['kode_obat_kfa'] ?? null,

            'nama_obat' =>
                $first['nama_obat'] ?? null,

            'satuan' =>
                $first['satuan'] ?? null,


            /*
            |--------------------------------------------------------------------------
            | STOK AWAL
            |--------------------------------------------------------------------------
            */

            'stok_awal_rutin' =>
                $stokAwalRutin,

            'stok_awal_program' =>
                $stokAwalProgram,

            'stok_awal_jkn' =>
                $stokAwalJkn,


            /*
            |--------------------------------------------------------------------------
            | PENERIMAAN
            |--------------------------------------------------------------------------
            */

            'penerimaan_rutin_pkd' =>
                $penerimaanRutin,

            'penerimaan_program' =>
                $penerimaanProgram,

            'penerimaan_jkn' =>
                $penerimaanJkn,


            /*
            |--------------------------------------------------------------------------
            | PENGGUNAAN
            |--------------------------------------------------------------------------
            */

            'penggunaan_rutin' =>
                $penggunaanRutin,

            'penggunaan_program' =>
                $penggunaanProgram,

            'penggunaan_jkn' =>
                $penggunaanJkn,


            /*
            |--------------------------------------------------------------------------
            | STOK AKHIR
            |--------------------------------------------------------------------------
            */

            'stok_akhir_rutin' =>
                $stokAkhirRutin,

            'stok_akhir_program' =>
                $stokAkhirProgram,

            'stok_akhir_jkn' =>
                $stokAkhirJkn,

            'stok_akhir' =>
                $stokAkhir,


            /*
            |--------------------------------------------------------------------------
            | LAINNYA
            |--------------------------------------------------------------------------
            */

            'stok_optimum' =>
                (float) ($first['stok_optimum'] ?? 0),

            'permintaan' =>
                $rows->sum(
                    fn ($row) =>
                        (float) ($row['permintaan'] ?? 0)
                ),

        ];

    })
    ->values();
}



    /**
     * Halaman utama LPLPO Bekasi.
     */
    public function index(Request $request): View
    {
        $this->authorizeLocalData();
        $startDate = $request->input(
            'start_date',
            now()->startOfMonth()->format('Y-m-d')
        );

        $endDate = $request->input(
            'end_date',
            now()->endOfMonth()->format('Y-m-d')
        );


        return view(
            'newlplpo.bekasi.index',
            [
                'startDate' => $startDate,
                'endDate'   => $endDate,
                'faskesOptions' => $this->lplpoService->faskesOptions(),
            ]
        );
    }


    public function rekap(Request $request)
{
    $startDate = $request->start_date
        ?? Carbon::now()->startOfMonth()->format('Y-m-d');

    $endDate = $request->end_date
        ?? Carbon::now()->endOfMonth()->format('Y-m-d');

    return view(
        'newlplpo.bekasi.rekap',
        compact(
            'startDate',
            'endDate'
        )
    );
}


public function rekapData(Request $request)
{
    $startDate = $request->start_date
        ?? Carbon::now()->startOfMonth()->format('Y-m-d');

    $endDate = $request->end_date
        ?? Carbon::now()->endOfMonth()->format('Y-m-d');

    try {

        $result = $this->getLplpoRekap(
            $startDate,
            $endDate
        );

        return response()->json([
            'success' => true,
            'data' => $result,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]);

    } catch (\Throwable $e) {

        Log::error(
            'LPLPO Bekasi Rekap Error',
            [
                'message' => $e->getMessage(),
                'start_date' => $startDate,
                'end_date' => $endDate,
            ]
        );

        return response()->json([
            'success' => false,
            'message' => 'Gagal mengambil rekap LPLPO.'
        ], 500);
    }
}



    /**
     * Data LPLPO.
     */
    public function data(Request $request): JsonResponse
    {
        $this->authorizeLocalData();
        $filters = $request->validate([
            'page' => 'nullable|integer|min:1|max:1000000',
            'limit' => 'nullable|integer|in:25,50,100',
            'start_date' => 'required|date_format:Y-m-d',
            'end_date' => 'required|date_format:Y-m-d|after_or_equal:start_date',
            'faskes_id' => 'nullable|integer|min:1',
            'mapping' => 'nullable|in:mapped,unmapped,invalid',
            'q' => 'nullable|string|max:150',
            'source' => 'nullable|in:RUTIN,PROGRAM,JKN',
        ]);
        try {
            return response()->json($this->lplpoService->getData($filters));
        } catch (Throwable $e) {
            Log::error('Bekasi local data query failed', ['exception_class' => get_class($e)]);
            return response()->json(['success' => false, 'message' => 'Gagal membaca database lokal.'], 500);
        }
    }

    private function authorizeLocalData(): void
    {
        abort_unless(auth()->check() && (int) auth()->user()->groupid === 1, 403);
    }
}
