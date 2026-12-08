<?php
namespace App\Http\Controllers\Dashboard;
use App\Http\Controllers\Controller;
use App\Services\Dashboard\KohortIbuService;
use Illuminate\Http\Request;
use App\Services\Dashboard\KohortIbu\RegionService;

class KohortIbuController extends Controller
{
    public function index(Request $request, KohortIbuService $service, RegionService $regions)
    {
        abort_unless((int) $request->user()->groupid === 1, 403);
        $input=$request->validate(['tahun'=>'nullable|integer|min:2020|max:2100','q'=>'nullable|string|max:100',
            'province_code'=>'nullable|string|max:30',
            'city_code'=>'nullable|string|max:30',
            'district_code'=>'nullable|string|max:30',
            'village_code'=>'nullable|string|max:30']);
        $year=(int)($input['tahun'] ?? now()->year);
        [$region, $regionOptions] = $regions->resolve($input);
        $query = $service->candidates($year);
        // Hanya kolom yang telah divalidasi oleh RegionService.
        foreach ($region as $column => $code) {
            $query->where('p.' . $column, $code);
        }
        if(!empty($input['q'])) $query->where(function($q) use($input){
            $q->where('p.name','like','%'.$input['q'].'%');
        });
        $patients=$query->orderBy('p.name')->orderBy('p.fhir_id')->paginate(25)->withQueryString();
        $rows=$service->rows($patients->getCollection(),$year);
        return response()->view('dashboard.kohort-ibu',compact('patients','rows','year','region','regionOptions'))->header('Cache-Control','private, no-store');
    }
}
