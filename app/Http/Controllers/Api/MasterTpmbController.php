<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\MasterTpmbRequest;
use App\Http\Resources\MasterTpmbResource;
use App\Models\MasterTpmb;
use Illuminate\Http\Request;

class MasterTpmbController extends Controller
{
    /**
     * Menampilkan daftar Master TPMB.
     */
    public function index(Request $request)
    {
        $validated = $request->validate([
            'search'      => 'nullable|string|max:255',
            'kodeFaskes'  => 'nullable|string|max:50',
            'status_tpmb' => 'nullable|in:aktif,tidak',
            'per_page'    => 'nullable|integer|min:1|max:100',
        ]);

        $query = MasterTpmb::query();

        if (!empty($validated['search'])) {
            $search = '%' . $validated['search'] . '%';

            $query->where(function ($q) use ($search) {
                $q->where('kode_tpmb', 'like', $search)
                    ->orWhere('nama_tpmb', 'like', $search)
                    ->orWhere('fhir_id', 'like', $search);
            });
        }

        foreach (['kodeFaskes', 'status_tpmb'] as $key) {
            if (isset($validated[$key])) {
                $query->where($key, $validated[$key]);
            }
        }

        return MasterTpmbResource::collection(
            $query
                ->orderBy('nama_tpmb')
                ->orderBy('id')
                ->paginate($validated['per_page'] ?? 20)
                ->withQueryString()
        );
    }

    /**
     * Menambahkan data Master TPMB.
     */
    public function store(MasterTpmbRequest $request)
    {
        $tpmb = MasterTpmb::create(
            $request->validated()
        );

        return (new MasterTpmbResource($tpmb->refresh()))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Menampilkan detail berdasarkan kode_tpmb.
     */
    public function show(string $id)
    {
        $tpmb = $this->findByKodeTpmb($id);

        return new MasterTpmbResource($tpmb);
    }

    /**
     * Memperbarui data berdasarkan kode_tpmb.
     */
    public function update(
        MasterTpmbRequest $request,
        string $id
    ) {
        $tpmb = $this->findByKodeTpmb($id);

        $tpmb->update($request->validated());

        return new MasterTpmbResource(
            $tpmb->refresh()
        );
    }

    /**
     * Menghapus data berdasarkan kode_tpmb.
     */
    public function destroy(string $id)
    {
        $tpmb = $this->findByKodeTpmb($id);

        $tpmb->delete();

        return response()->noContent();
    }

    /**
     * Mencari record berdasarkan kode_tpmb.
     */
    protected function findByKodeTpmb(
        string $kodeTpmb
    ): MasterTpmb {
        return MasterTpmb::query()
            ->where('kode_tpmb', $kodeTpmb)
            ->firstOrFail();
    }
}
