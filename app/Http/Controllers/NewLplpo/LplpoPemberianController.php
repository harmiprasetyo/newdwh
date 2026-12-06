<?php

namespace App\Http\Controllers\NewLplpo;

use App\Http\Controllers\Controller;
use App\Models\NewLplpo\Report;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Yajra\DataTables\Facades\DataTables;
use App\Models\Master\MasterFaskes;
use App\Models\NewLplpo\Item;
use Illuminate\Support\Facades\DB;
use App\Models\NewLplpo\MasterDataObat as MasterObat;
use App\Models\NewLplpo\Program;



class LplpoPemberianController extends Controller
{
    /**
     * Halaman daftar laporan yang siap diberikan obat
     */
    public function index()
    {
        return view('newlplpo.pemberian');
    }

    /**
     * Datatable
     */
    public function datatable(Request $request)
    {


    $user = Auth::user();

        $query = Report::query()
    ->leftJoin(
        'master_faskes',
        'master_faskes.kodeFaskes',
        '=',
        'new_lplpo_reports.kode_faskes'
    )
    ->withCount('items')
    ->where('report_status','VERIFIED')
    ->where('master_faskes.kodeKabupaten',$user->kodeKota)
    ->when($request->bulan,function($q) use($request){
        $q->where('new_lplpo_reports.bulan',$request->bulan);
    })
    ->when($request->tahun,function($q) use($request){
        $q->where('new_lplpo_reports.tahun',$request->tahun);
    })
    ->select([
        'new_lplpo_reports.*',
        'master_faskes.namaFaskes as nama_faskes'
    ]);

   return DataTables::of($query)

    ->addIndexColumn()

    ->addColumn('items_count', function ($row) {
        return $row->items()->count();
    })

    ->editColumn('created_at', function ($row) {
        return optional($row->created_at)->format('d/m/Y');
    })

    ->addColumn('status_badge', function ($row) {

        return '<span class="badge bg-success">'
            .$row->report_status.
            '</span>';

    })

    ->addColumn('action', function ($row) {

        return '<a href="'.route('newlplpo.pemberian.detail',$row->id).'"
                    class="btn btn-primary btn-sm">
                    <i class="bi bi-eye"></i>
                </a> <button type="button"
                    class="btn btn-danger btn-sm btn-cancel-verification"
                    data-url="'.e(route('newlplpo.pemberian.cancel-verification', $row->id)).'"
                    title="Batalkan Verifikasi" aria-label="Batalkan Verifikasi">
                    <i class="bi bi-arrow-counterclockwise"></i>
                </button>';

    })

    ->rawColumns(['status_badge','action'])

    ->make(true);
    }

    /** Kembalikan laporan ke verifikasi tanpa mengubah pemberian obat. */
    public function cancelVerification($id)
    {
        $user = Auth::user();
        abort_unless($user && in_array((int) $user->groupid, [1, 2], true), 403);
        abort_if(trim((string) $user->kodeKota) === '', 403);

        return DB::transaction(function () use ($id, $user) {
            $report = Report::query()
                ->whereKey($id)
                ->whereIn('kode_faskes', MasterFaskes::query()
                    ->where('kodeKabupaten', $user->kodeKota)
                    ->select('kodeFaskes'))
                ->lockForUpdate()
                ->firstOrFail();

            if (strtoupper((string) $report->report_status) !== 'VERIFIED') {
                return response()->json([
                    'success' => false,
                    'message' => 'Hanya laporan VERIFIED yang dapat dibatalkan.'
                ], 409);
            }

            $report->update(['report_status' => 'SUBMITED']);

            return response()->json([
                'success' => true,
                'message' => 'Verifikasi dibatalkan. Laporan kembali ke tahap verifikasi.'
            ]);
        });
    }

    /**
     * Detail laporan
     */

 /* public function detail($id)
{
    $report = Report::findOrFail($id);

    $items = Item::with('program')
        ->where('report_id', $report->id)
        ->orderBy('program_id')
        ->orderBy('nama_obat')
        ->get();

    $faskes = MasterFaskes::with([
        'type',
        'provinsi',
        'kota',
        'kecamatan'
    ])
    ->where('kodeFaskes', $report->kode_faskes)
    ->firstOrFail();

    return view(
        'newlplpo.pemberian_detail',
        compact(
            'report',
            'items',
            'faskes'
        )
    );
}*/
public function detail($id)
{
    $report = $this->scopedReport($id)->with('kunjungan')->firstOrFail();
    if ($report->isSusulan()) {
        $reguler = Report::with('kunjungan')
            ->where('kode_faskes', $report->kode_faskes)
            ->where('bulan', $report->bulan)->where('tahun', $report->tahun)
            ->where('jenis_lplpo', Report::JENIS_REGULER)->whereHas('kunjungan')
            ->orderByRaw('created_at IS NULL')->orderBy('created_at')->orderBy('id')->first();
        $report->setRelation('kunjungan', $reguler?->kunjungan);
    }

    /*
    |--------------------------------------------------------------------------
    | FASKES
    |--------------------------------------------------------------------------
    */

    $faskes = MasterFaskes::with([
        'type',
        'provinsi',
        'kota',
        'kecamatan'
    ])
    ->where('kodeFaskes', $report->kode_faskes)
    ->first();

    /*
    |--------------------------------------------------------------------------
    | ITEM LPLPO
    |--------------------------------------------------------------------------
    */

    $items = Item::with('program')
        ->where('report_id', $report->id)
        ->orderBy('program_id')
        ->orderBy('nama_obat')
        ->get();

    /*
    |--------------------------------------------------------------------------
    | MASTER OBAT
    |--------------------------------------------------------------------------
    |
    | Ambil status:
    | - Obat Esensial
    | - Formularium Puskesmas
    |
    | berdasarkan:
    | kode faskes
    | kode obat
    | tahun laporan
    |
    */

    $masterStokMinimal = DB::table(
        'master_stokminimal_obat'
    )
    ->where(
        'kodeFaskes',
        $report->kode_faskes
    )
    ->where(
        'tahun',
        $report->tahun
    )
    ->whereIn(
        'kode_obat',
        $items->pluck('kode_obat')
    )
    ->select([
        'kode_obat',
        'obat_esensial',
        'obat_formularium_puskesmas',
        'stok_minimal',
        'stok_optimum',
    ])
    ->get()
    ->keyBy('kode_obat');

    /*
    |--------------------------------------------------------------------------
    | TEMPELKAN DATA MASTER KE ITEM
    |--------------------------------------------------------------------------
    */

    $items->each(function ($item) use ($masterStokMinimal) {

        $master =
            $masterStokMinimal->get(
                $item->kode_obat
            );

        $item->obat_esensial =
            $master->obat_esensial ?? null;

        $item->obat_formularium_puskesmas =
            $master->obat_formularium_puskesmas ?? null;

        $item->stok_minimal_master =
            $master->stok_minimal ?? null;

        $item->stok_optimum_master =
            $master->stok_optimum ?? null;
    });

    /*
    |--------------------------------------------------------------------------
    | MASTER OBAT UNTUK TAMBAH OBAT
    |--------------------------------------------------------------------------
    */

    $masterObats = MasterObat::orderBy('nama_obat')
        ->get([
            'id',
            'kode_obat',
            'nama_obat',
            'satuan'
        ]);

    /*
    |--------------------------------------------------------------------------
    | MASTER PROGRAM
    |--------------------------------------------------------------------------
    */

    $programs = Program::orderBy('program_name')
        ->get([
            'id',
            'program_name'
        ]);

    return view(
        'newlplpo.pemberian_detail',
        compact(
            'report',
            'faskes',
            'items',
            'masterObats',
            'programs'
        )
    );
}

    /**
     * Update jumlah pemberian
     * (Tahap II)
     */


private function scopedReport($id)
{
    $user = Auth::user();
    abort_unless($user && in_array((int) $user->groupid, [1, 2], true), 403);
    abort_if(trim((string) $user->kodeKota) === '', 403);
    return Report::whereKey($id)->whereIn('kode_faskes', MasterFaskes::query()
        ->where('kodeKabupaten', $user->kodeKota)->select('kodeFaskes'));
}

private function lockedVerifiedReport($id)
{
    $report = $this->scopedReport($id)->lockForUpdate()->firstOrFail();
    abort_unless(strtoupper((string) $report->report_status) === 'VERIFIED', 409,
        'Laporan tidak lagi berstatus VERIFIED. Muat ulang halaman.');
    return $report;
}

public function updatePemberian(Request $request, $id)
{
    $data = $request->validate(['pemberian_program_pkd' => 'required|integer|min:0|max:2147483647']);
    return DB::transaction(function () use ($id, $data) {
        $item = Item::findOrFail($id);
        $report = $this->lockedVerifiedReport($item->report_id);
        $item = Item::where('report_id', $report->id)->whereKey($id)->lockForUpdate()->firstOrFail();
        $item->update($data);
        return response()->json(['success' => true, 'value' => $item->pemberian_program_pkd,
            'message' => 'Pemberian berhasil disimpan.']);
    });
}

public function finish($id)
{
    return DB::transaction(function () use ($id) {
        $report = $this->lockedVerifiedReport($id);
        $belumDiisi = Item::where('report_id', $id)->where(function ($q) {
            $q->whereNull('pemberian_program_pkd')->orWhereNull('pemberian_jkn');
        })->exists();
        if ($belumDiisi) {
            return response()->json(['success' => false,
                'message' => 'Masih ada item obat yang belum diinput pemberiannya.'], 422);
        }
        $report->update(['report_status' => 'FINAL']);
        return response()->json(['success' => true, 'message' => 'Laporan berhasil diselesaikan.']);
    });
}

public function tambahObat(Request $request, $reportId)
{
    $request->validate([
        'kode_obat' => 'required',
        'program_id' => 'required|integer',
        'jumlah_pemberian' => 'required|integer|min:1|max:2147483647',
    ]);

    return DB::transaction(function () use ($request, $reportId) {
    $report = $this->lockedVerifiedReport($reportId);

    /*
    |--------------------------------------------------------------------------
    | Ambil master obat
    |--------------------------------------------------------------------------
    */

    $obat = MasterObat::where(
        'kode_obat',
        $request->kode_obat
    )->first();

    if (!$obat) {

        return response()->json([
            'success' => false,
            'message' => 'Obat tidak ditemukan di master obat.'
        ], 422);

    }

    /*
    |--------------------------------------------------------------------------
    | Cek apakah obat + program sudah ada
    |--------------------------------------------------------------------------
    */

    $existing = Item::where('report_id', $report->id)
        ->where('kode_obat', $request->kode_obat)
        ->where('program_id', $request->program_id)
        ->exists();

    if ($existing) {

        return response()->json([
            'success' => false,
            'message' => 'Obat tersebut sudah ada pada program yang dipilih.'
        ], 422);

    }

    /*
    |--------------------------------------------------------------------------
    | Simpan
    |--------------------------------------------------------------------------
    */

    $item = DB::transaction(function () use (
        $request,
        $report,
        $obat
    ) {

        return Item::create([

            'report_id' => $report->id,

            'program_id' => $request->program_id,

            'kode_obat' => $obat->kode_obat,

            'nama_obat' => $obat->nama_obat,

            'satuan' => $obat->satuan,


            /*
            |--------------------------------------------------------------------------
            | Semua nilai awal = 0
            |--------------------------------------------------------------------------
            */

            'stok_awal_progam_pkd' => 0,

            'stok_awal_jkn' => 0,

            'penerimaan_program_pkd' => 0,

            'penerimaan_jkn' => 0,

            'persediaan_program_pkd' => 0,

            'persediaan_jkn' => 0,

            'pemakaian_program_pkd' => 0,

            'pemakaian_jkn' => 0,

            'item_expired_pkd' => 0,

            'item_expired_jkn' => 0,

            'stok_akhir_program_pkd' => 0,

            'stok_akhir_jkn' => 0,

            'stok_minimum' => 0,

            'stok_optimum' => 0,

            'permintaan' => 0,


            /*
            |--------------------------------------------------------------------------
            | Hasil input user
            |--------------------------------------------------------------------------
            */

            'pemberian_program_pkd' => $request->jumlah_pemberian,

            'pemberian_jkn' => 0,

        ]);

    });

    return response()->json([

        'success' => true,

        'message' => 'Obat berhasil ditambahkan ke laporan.',

        'data' => $item

    ]);
    });
}
}
