<?php

namespace App\Services\NewLplpo;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * One annual configuration per imported Bekasi drug, shared citywide.
 * Does not write to per-facility settings or any imported master/stock/report.
 */
final class BekasiEssentialStockService
{
    private const TABLE = 'bekasi_lplpo_stok_esensial_kota';
    private const MAX_COPY = 10000;

    private function drugQuery(): Builder
    {
        return DB::table('bekasi_lplpo_obat as o')
            ->join('bekasi_lplpo_satuan as u', 'u.id', '=', 'o.satuan_id');
    }

    public function drugs()
    {
        return $this->drugQuery()
            ->orderBy('o.nama_obat')->orderBy('u.nama_satuan')->orderBy('o.id')
            ->get(['o.id', 'o.kode_obat_kfa', 'o.nama_obat', 'u.nama_satuan']);
    }

    private function displayQuery(): Builder
    {
        return DB::table(self::TABLE . ' as e')
            ->join('bekasi_lplpo_obat as o', 'o.id', '=', 'e.obat_id')
            ->join('bekasi_lplpo_satuan as u', 'u.id', '=', 'o.satuan_id')
            ->select('e.*', 'o.kode_obat_kfa', 'o.nama_obat', 'u.nama_satuan');
    }

    public function page(int $year, string $q, ?string $essential)
    {
        $query = $this->displayQuery()->where('e.tahun', $year);
        if ($q !== '') {
            $query->where(function (Builder $search) use ($q) {
                $like = '%' . $q . '%';
                $search->where('o.nama_obat', 'like', $like)
                    ->orWhere('o.kode_obat_kfa', 'like', $like)
                    ->orWhere('u.nama_satuan', 'like', $like);
            });
        }
        if ($essential !== null && $essential !== '') {
            $query->where('e.obat_esensial', (int) $essential);
        }

        return $query->orderBy('o.nama_obat')->orderBy('u.nama_satuan')
            ->orderBy('e.id')->paginate(50);
    }

    public function find(string $id): object
    {
        $row = $this->displayQuery()->where('e.id', $id)->first();
        abort_unless($row, 404, 'Pengaturan obat Kota Bekasi tidak ditemukan.');

        return $row;
    }

    private function actorValues(string $actor): array
    {
        return ['updated_by' => $actor, 'updated_at' => now()];
    }

    private function isDuplicate(QueryException $e): bool
    {
        // MySQL/MariaDB duplicate key. SQLite fixture handled by the pre-check.
        return (int) ($e->errorInfo[1] ?? 0) === 1062;
    }

    public function create(array $data, string $actor): void
    {
        $values = BekasiEssentialStockRules::thresholds($data);

        try {
            DB::transaction(function () use ($data, $values, $actor) {
                if (!$this->drugQuery()->where('o.id', $data['obat_id'])->exists()) {
                    throw ValidationException::withMessages([
                        'obat_id' => 'Pilih obat dari master import Bekasi.',
                    ]);
                }

                $key = ['tahun' => $data['tahun'], 'obat_id' => $data['obat_id']];
                if (DB::table(self::TABLE)->where($key)->exists()) {
                    throw ValidationException::withMessages([
                        'obat_id' => 'Obat ini sudah diatur untuk Kota Bekasi pada tahun tersebut. Gunakan Edit.',
                    ]);
                }

                DB::table(self::TABLE)->insert($key + $values + $this->actorValues($actor) + [
                    'created_by' => $actor,
                    'created_at' => now(),
                ]);
            }, 3);
        } catch (QueryException $e) {
            if ($this->isDuplicate($e)) {
                throw ValidationException::withMessages([
                    'obat_id' => 'Pengaturan obat untuk tahun tersebut sudah ada. Gunakan Edit.',
                ]);
            }
            throw $e;
        }
    }

    public function update(string $id, array $data, string $actor): object
    {
        $values = BekasiEssentialStockRules::thresholds($data);

        return DB::transaction(function () use ($id, $values, $actor) {
            $row = DB::table(self::TABLE)->where('id', $id)->lockForUpdate()->first();
            abort_unless($row, 404, 'Pengaturan tidak ditemukan.');

            // Only quantities and flags are mutable. Drug/year stay the same.
            DB::table(self::TABLE)->where('id', $id)->update($values + $this->actorValues($actor));

            return $row;
        }, 3);
    }

    public function delete(string $id): object
    {
        return DB::transaction(function () use ($id) {
            $row = DB::table(self::TABLE)->where('id', $id)->lockForUpdate()->first();
            abort_unless($row, 404, 'Pengaturan tidak ditemukan.');

            DB::table(self::TABLE)->where('id', $id)->delete();

            return $row;
        }, 3);
    }

    /**
     * Copy citywide settings between years. Existing target rows are never overwritten.
     * If a concurrent insert wins the unique constraint, roll back the entire copy.
     */
    public function copyYear(int $from, int $to, string $actor): array
    {
        if ($from === $to || min($from, $to) < BekasiEssentialStockRules::MIN_YEAR
            || max($from, $to) > BekasiEssentialStockRules::MAX_YEAR) {
            throw ValidationException::withMessages([
                'tahun_tujuan' => 'Pilih dua tahun yang berbeda dan valid.',
            ]);
        }

        try {
            return DB::transaction(function () use ($from, $to, $actor) {
                $source = DB::table(self::TABLE)->where('tahun', $from)
                    ->orderBy('obat_id')->limit(self::MAX_COPY + 1)->get();
                abort_if($source->count() > self::MAX_COPY, 422, 'Terlalu banyak pengaturan untuk disalin.');

                $target = DB::table(self::TABLE)->where('tahun', $to)
                    ->pluck('obat_id')->map(fn ($id) => (string) $id)->flip();

                $pending = [];
                $skipped = 0;

                foreach ($source as $row) {
                    if ($target->has((string) $row->obat_id)) {
                        $skipped++;
                        continue;
                    }

                    $pending[] = [
                        'tahun' => $to,
                        'obat_id' => $row->obat_id,
                        'stok_minimal' => $row->stok_minimal,
                        'stok_optimum' => $row->stok_optimum,
                        'obat_esensial' => $row->obat_esensial,
                        'obat_formularium_puskesmas' => $row->obat_formularium_puskesmas,
                        'created_by' => $actor,
                        'created_at' => now(),
                        'updated_by' => $actor,
                        'updated_at' => now(),
                    ];
                }

                foreach (array_chunk($pending, 200) as $batch) {
                    DB::table(self::TABLE)->insert($batch);
                }

                return ['added' => count($pending), 'skipped' => $skipped];
            }, 3);
        } catch (QueryException $e) {
            if ($this->isDuplicate($e)) {
                throw ValidationException::withMessages([
                    'tahun_tujuan' => 'Ada perubahan bersamaan pada tahun tujuan. Tidak ada data yang ditimpa. Silakan ulangi.',
                ]);
            }
            throw $e;
        }
    }
}
