<?php

namespace App\Services\NewLplpo;

use Illuminate\Support\Facades\DB;

class BekasiFaskesMappingService
{
    private const KODE_KABUPATEN = '3275';
    private const TYPE_PUSKESMAS = 1;
    private const TABLE_SOURCE = 'bekasi_lplpo_faskes';
    private const TABLE_MASTER = 'master_faskes';

    /** Normalize names without fuzzy matching. */
    public function normalizeName(?string $name): string
    {
        return BekasiFaskesIdentity::normalizeName($name);
    }

    private function getMasterFaskes()
    {
        return DB::table(self::TABLE_MASTER)
            ->where('kodeKabupaten', self::KODE_KABUPATEN)
            ->where('typeFaskes', self::TYPE_PUSKESMAS)
            ->select(['kodeFaskes', 'namaFaskes'])
            ->orderBy('namaFaskes')
            ->get()
            ->groupBy(fn ($row) => $this->normalizeName($row->namaFaskes));
    }

    /** Default: unmapped only. Refresh: all automatic mappings. Manual mappings are always excluded. */
    public function sync(bool $refresh = false, bool $dryRun = false): array
    {
        BekasiFaskesIdentity::assertReady();

        $masters = $this->getMasterFaskes();
        $summary = [
            'total' => 0,
            'matched' => 0,
            'updated' => 0,
            'would_update' => 0,
            'unchanged' => 0,
            'unmatched' => 0,
            'ambiguous' => 0,
            'details' => [],
        ];

        // Guard 1: exclude manual mappings in both default and refresh modes.
        $query = DB::table(self::TABLE_SOURCE)
            ->where('mapping_manual', false)
            ->select(['id', 'kode_sarana', 'nama_fasyankes', 'nama_pkm', 'kodeMasterFaskes']);

        if (!$refresh) {
            $query->whereNull('kodeMasterFaskes');
        }

        $query->chunkById(100, function ($rows) use ($masters, $refresh, $dryRun, &$summary) {
            foreach ($rows as $row) {
                $summary['total']++;
                $normalizedName = $this->normalizeName($row->nama_pkm);
                $candidates = $normalizedName === ''
                    ? collect()
                    : $masters->get($normalizedName, collect());

                $detail = [
                    'kode_sarana' => $row->kode_sarana,
                    'nama_pkm' => $row->nama_pkm,
                    'normalized_name' => $normalizedName,
                    'old_code' => $row->kodeMasterFaskes,
                    'new_code' => null,
                    'master_name' => null,
                    'status' => null,
                ];

                if ($candidates->isEmpty()) {
                    $summary['unmatched']++;
                    $detail['status'] = 'UNMATCHED';
                } elseif ($candidates->count() > 1) {
                    $summary['ambiguous']++;
                    $detail['status'] = 'AMBIGUOUS';
                } else {
                    $master = $candidates->first();
                    $summary['matched']++;
                    $detail['new_code'] = $master->kodeFaskes;
                    $detail['master_name'] = $master->namaFaskes;

                    if ($row->kodeMasterFaskes === $master->kodeFaskes) {
                        $summary['unchanged']++;
                        $detail['status'] = 'UNCHANGED';
                    } elseif ($dryRun) {
                        $summary['would_update']++;
                        $detail['status'] = 'WOULD_UPDATE';
                    } else {
                        // Guard 2: atomic condition protects a concurrent manual save.
                        $updateQuery = DB::table(self::TABLE_SOURCE)
                            ->where('id', $row->id)
                            ->where('nama_pkm', $row->nama_pkm)
                            ->where('mapping_manual', false);

                        if (!$refresh || $row->kodeMasterFaskes === null) {
                            $updateQuery->whereNull('kodeMasterFaskes');
                        } else {
                            $updateQuery->where('kodeMasterFaskes', $row->kodeMasterFaskes);
                        }

                        $affected = $updateQuery->update([
                            'kodeMasterFaskes' => $master->kodeFaskes,
                            'updated_at' => now(),
                        ]);

                        if ($affected > 0) {
                            $summary['updated']++;
                            $detail['status'] = 'UPDATED';
                        } else {
                            $detail['status'] = 'SKIPPED_CHANGED';
                        }
                    }
                }

                $summary['details'][] = $detail;
            }
        });

        return $summary;
    }
}
