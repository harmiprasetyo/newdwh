<?php
namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\KohortBayi\KohortBayiService;
use Illuminate\Http\Request;

class KohortBayiController extends Controller
{
    public function index(Request $request, KohortBayiService $service)
    {
        abort_unless((int) ($request->user()->groupid ?? 0) === 1, 403);
        $input = $request->validate([
            'tahun' => 'nullable|integer|min:1900|max:2100',
            'q' => 'nullable|string|max:100',
        ]);
        $year = (int) ($input['tahun'] ?? now()->year);
        $patients = $service->patients($year, $input['q'] ?? '');
        $rows = $service->rows($patients->getCollection(), $year);
        return response()->view('dashboard.kohort-bayi', compact('patients','rows','year'))
            ->header('Cache-Control', 'private, no-store');
    }
}
