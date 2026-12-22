<?php

namespace App\Http\Controllers\NewLplpo;

use App\Http\Controllers\Controller;
use App\Http\Middleware\BekasiEssentialDinkesOnly;
use App\Services\NewLplpo\BekasiEssentialStockRules as Rules;
use App\Services\NewLplpo\BekasiEssentialStockService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class BekasiEssentialStockController extends Controller
{
    private const INDEX = 'newlplpo.bekasi.stok-esensial.index';

    public function __construct(private BekasiEssentialStockService $service)
    {
    }

    private function authorizeAccess(Request $request): void
    {
        // Same authorization as sidebar and route middleware, no facility assignment.
        abort_unless(BekasiEssentialDinkesOnly::allows($request->user()), 403);
    }

    private function yearRules(): array
    {
        return ['required', 'integer', 'min:' . Rules::MIN_YEAR, 'max:' . Rules::MAX_YEAR];
    }

    private function valueRules(): array
    {
        $quantity = ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,4})?$/D'];

        return [
            'stok_minimal' => $quantity,
            'stok_optimum' => $quantity,
            'obat_esensial' => ['required', 'boolean'],
            'obat_formularium_puskesmas' => ['required', 'boolean'],
        ];
    }

    private function noFacilityRules(): array
    {
        // Reject stale per-facility write forms instead of silently promoting them to citywide.
        return [
            'kodeFaskes' => ['prohibited'],
            'faskes' => ['prohibited'],
            'scope_version' => ['required', Rule::in(['city-v1'])],
        ];
    }

    private function actor(Request $request): string
    {
        $id = $request->user()->userid ?? null;
        abort_unless(is_string($id) && $id !== '' && strlen($id) <= 36, 403, 'Identitas pengguna tidak valid.');

        return $id;
    }

    private function goTo(int $year, string $message)
    {
        return redirect()->route(self::INDEX, ['tahun' => $year])->with('success', $message);
    }

    public function index(Request $request)
    {
        $this->authorizeAccess($request);
        $filters = $request->validate([
            'tahun' => ['nullable', 'integer', 'min:' . Rules::MIN_YEAR, 'max:' . Rules::MAX_YEAR],
            'q' => ['nullable', 'string', 'max:100'],
            'esensial' => ['nullable', Rule::in(['0', '1'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $year = (int) ($filters['tahun'] ?? now()->year);
        $q = trim($filters['q'] ?? '');
        $essential = isset($filters['esensial']) ? (string) $filters['esensial'] : null;
        $rows = $this->service->page($year, $q, $essential)
            ->appends(['tahun' => $year, 'q' => $q, 'esensial' => $essential]);

        return response()->view('newlplpo.bekasi.stok-esensial.index',
            compact('year', 'q', 'essential', 'rows'))->header('Cache-Control', 'private, no-store');
    }

    public function create(Request $request)
    {
        $this->authorizeAccess($request);
        $filters = $request->validate([
            'tahun' => ['nullable', 'integer', 'min:' . Rules::MIN_YEAR, 'max:' . Rules::MAX_YEAR],
        ]);

        $year = (int) ($filters['tahun'] ?? now()->year);
        $row = null;
        $drugs = $this->service->drugs();

        return response()->view('newlplpo.bekasi.stok-esensial.form',
            compact('year', 'row', 'drugs'))->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request)
    {
        $this->authorizeAccess($request);
        $data = $request->validate($this->valueRules() + $this->noFacilityRules() + [
            'obat_id' => ['required', 'integer', 'min:1'],
            'tahun' => $this->yearRules(),
        ]);

        $this->service->create($data, $this->actor($request));

        return $this->goTo((int) $data['tahun'], 'Pengaturan obat Kota Bekasi berhasil disimpan.');
    }

    public function edit(Request $request, string $id)
    {
        $this->authorizeAccess($request);
        $row = $this->service->find($id);
        $year = (int) $row->tahun;
        $drugs = collect();

        return response()->view('newlplpo.bekasi.stok-esensial.form',
            compact('row', 'year', 'drugs'))->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, string $id)
    {
        $this->authorizeAccess($request);
        $data = $request->validate($this->valueRules() + $this->noFacilityRules() + [
            'obat_id' => ['prohibited'], 'tahun' => ['prohibited'],
        ]);

        $row = $this->service->update($id, $data, $this->actor($request));

        return $this->goTo((int) $row->tahun, 'Pengaturan obat Kota Bekasi berhasil diubah.');
    }

    public function destroy(Request $request, string $id)
    {
        $this->authorizeAccess($request);
        $request->validate($this->noFacilityRules());
        $row = $this->service->delete($id);

        return $this->goTo((int) $row->tahun, 'Pengaturan kota dihapus. Master import tetap utuh.');
    }

    public function duplicate(Request $request)
    {
        $this->authorizeAccess($request);
        $data = $request->validate($this->noFacilityRules() + [
            'tahun_asal' => $this->yearRules(),
            'tahun_tujuan' => array_merge($this->yearRules(), ['different:tahun_asal']),
        ]);

        $result = $this->service->copyYear(
            (int) $data['tahun_asal'], (int) $data['tahun_tujuan'], $this->actor($request)
        );

        return $this->goTo((int) $data['tahun_tujuan'],
            $result['added'] . ' pengaturan kota disalin, ' . $result['skipped'] . ' sudah ada (tidak ditimpa).');
    }
}
