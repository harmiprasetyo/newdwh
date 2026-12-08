<?php
namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\KohortBayi\KohortBayiService;
use Illuminate\Http\Request;
use App\Services\Dashboard\KohortBayi\RegionService;

class KohortBayiController extends Controller
{
    public function index(Request $request, KohortBayiService $service, RegionService $regions)
    {
        abort_unless((int) ($request->user()->groupid ?? 0) === 1, 403);
        $input = $request->validate([
            'tahun' => 'nullable|integer|min:1900|max:2100',
            'q' => 'nullable|string|max:100',
            'province_code' => 'nullable|string|max:30',
            'city_code' => 'nullable|string|max:30',
            'district_code' => 'nullable|string|max:30',
            'village_code' => 'nullable|string|max:30',

        ]);
        $year = (int) ($input['tahun'] ?? now()->year);
        [$region, $regionOptions] = $regions->resolve($input);
        $patients = $service->patients($year, $input['q'] ?? '', $region);
        $rows = $service->rows($patients->getCollection(), $year);
        return response()->view('dashboard.kohort-bayi', compact('patients','rows','year','region','regionOptions'))
            ->header('Cache-Control', 'private, no-store');
    }
}
