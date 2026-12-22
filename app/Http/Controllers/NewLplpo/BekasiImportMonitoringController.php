<?php
namespace App\Http\Controllers\NewLplpo;

use App\Http\Controllers\Controller;
use App\Services\NewLplpo\BekasiImportMonitoringService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BekasiImportMonitoringController extends Controller
{
    private function authorizeMonitoring(Request $request): void
    {
        // Conservative default: administrators only. Expand after reviewing user location policy.
        abort_unless((int) $request->user()->groupid === 1, 403);
    }

    public function masterOptions(Request $request)
    {
        $this->authorizeMonitoring($request);
        return response()->json(DB::table('master_faskes')->where('kodeKabupaten','3275')
            ->where('typeFaskes',1)->orderBy('namaFaskes')->get(['kodeFaskes','namaFaskes']));
    }

    public function saveMapping(Request $request, int $id)
    {
        $this->authorizeMonitoring($request);
        $data = $request->validate(['kodeFaskes'=>'required|string|max:20']);
        DB::transaction(function () use ($id, $data, $request) {
            $row = DB::table('bekasi_lplpo_faskes')->where('id',$id)->lockForUpdate()->first();
            abort_unless($row,404);
            $master = DB::table('master_faskes')->where('kodeFaskes',$data['kodeFaskes'])
                ->where('kodeKabupaten','3275')->where('typeFaskes',1)->lockForUpdate()->first();
            abort_unless($master,422,'Puskesmas tidak valid.');
            DB::table('bekasi_lplpo_faskes')->where('id',$id)->update([
                'kodeMasterFaskes'=>$master->kodeFaskes, 'mapping_manual'=>true,
                'mapping_manual_at'=>now(), 'mapping_manual_by'=>(string)$request->user()->getAuthIdentifier(),
                'updated_at'=>now(),
            ]);
        });
        return response()->json(['success'=>true]);
    }

    public function index(Request $request)
    {
        $this->authorizeMonitoring($request);
        return view('newlplpo.bekasi.monitoring.index');
    }

    public function summary(Request $request, BekasiImportMonitoringService $service)
    {
        $this->authorizeMonitoring($request);
        return response()->json($service->summary())->header('Cache-Control','no-store');
    }

    public function states(Request $request, BekasiImportMonitoringService $service)
    {
        $this->authorizeMonitoring($request);
        $filters = $request->validate(['page'=>'sometimes|integer|min:1|max:100000']);
        return response()->json($service->states((int)($filters['page'] ?? 1)))->header('Cache-Control','no-store');
    }

    public function logs(Request $request, BekasiImportMonitoringService $service)
    {
        $this->authorizeMonitoring($request);
        $filters = $request->validate(['page'=>'sometimes|integer|min:1|max:100000','scope'=>'nullable|string|max:21','status'=>'nullable|in:success,failed','from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d']);
        if (!empty($filters['from']) && !empty($filters['to'])) abort_if($filters['from'] > $filters['to'],422,'Periode tidak valid.');
        return response()->json($service->logs($filters))->header('Cache-Control','no-store');
    }
}
