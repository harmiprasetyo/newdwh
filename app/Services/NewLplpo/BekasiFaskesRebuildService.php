<?php

namespace App\Services\NewLplpo;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class BekasiFaskesRebuildService
{
    private const PROTECTED_TABLES = [
        'raw', 'items', 'stocks', 'obat', 'satuan', 'sources', 'sync_states', 'sync_logs',
    ];

    public function __construct(private BekasiFaskesMappingService $mapping)
    {
    }

    private function table(string $suffix)
    {
        return DB::table('bekasi_lplpo_' . $suffix);
    }

    private function fail(string $message): never
    {
        throw new RuntimeException($message);
    }

    public function inspect(): array
    {
        return $this->plan()['summary'];
    }

    /**
     * Build the plan from RAW, not the old (possibly incorrect) name or master mapping.
     * Only one-to-one report reconstruction is supported; abort on split/merge.
     */
    private function plan(): array
    {
        $identities = [];
        $reportTargets = [];
        $uniqueReportTargets = [];
        $oldRows = $this->table('faskes')->orderBy('id')->get();
        $old = [];
        $existingReports = $this->table('reports')->get()->keyBy('id');
        $occupied = [];
        $legacy = 0;

        foreach ($oldRows as $row) {
            $hash = BekasiFaskesIdentity::hash($row->kode_sarana, $row->nama_pkm);
            if (isset($old[$hash])) {
                $this->fail("Faskes duplikat identitas: ID {$row->id}");
            }
            if (($row->identity_hash ?? null) === null) {
                $legacy++;
                if ((bool) $row->mapping_manual) {
                    $this->fail("Mapping manual legacy pada faskes ID {$row->id}; review dahulu, tidak direset.");
                }
            } elseif ($row->identity_hash !== $hash
                || $row->nama_pkm_normalized !== BekasiFaskesIdentity::normalizeName($row->nama_pkm)) {
                $this->fail("Hash identitas tidak sesuai untuk faskes ID {$row->id}");
            }
            $old[$hash] = $row;
        }

        foreach ($existingReports as $r) {
            $occupied[$this->reportKey((int) $r->faskes_id, $r->nomor_lplpo, $r->tanggal)] = (int) $r->id;
        }

        $rawCount = $this->table('raw')->count();
        $itemCount = $this->table('items')->count();
        if ($rawCount !== $itemCount) {
            $this->fail("Jumlah raw ({$rawCount}) dan item ({$itemCount}) tidak sama.");
        }

        $stockCount = $this->table('stocks')->count();
        if ($stockCount !== $itemCount * 3) {
            $this->fail('Jumlah stok bukan tiga per item.');
        }

        $validSources = $this->table('sources')->whereIn('kode', ['RUTIN', 'PROGRAM', 'JKN'])->pluck('id');
        if ($validSources->count() !== 3 || $this->table('sources')->count() !== 3) {
            $this->fail('Master sumber stok tidak sesuai (RUTIN, PROGRAM, JKN).');
        }

        $invalidStock = $this->table('items')->leftJoin('bekasi_lplpo_stocks as s', 's.item_id', '=', 'bekasi_lplpo_items.id')
            ->select('bekasi_lplpo_items.id')
            ->groupBy('bekasi_lplpo_items.id')
            ->havingRaw('COUNT(s.id) <> 3 OR COUNT(DISTINCT s.source_id) <> 3')
            ->first();
        if ($invalidStock || $this->table('stocks')->whereNotIn('source_id', $validSources)->exists()) {
            $this->fail('Ada item tanpa tiga sumber stok yang valid.');
        }

        $seen = 0;
        $wrong = 0;
        $uniqueNames = [];
        $this->table('raw as raw')
            ->leftJoin('bekasi_lplpo_items as i', 'i.raw_id', '=', 'raw.id')
            ->leftJoin('bekasi_lplpo_reports as r', 'r.id', '=', 'i.report_id')
            ->leftJoin('bekasi_lplpo_faskes as f', 'f.id', '=', 'r.faskes_id')
            ->leftJoin('bekasi_lplpo_obat as o', 'o.id', '=', 'i.obat_id')
            ->select([
                'raw.id as raw_id', 'raw.payload', 'i.id as item_id', 'i.identity_hash as item_hash',
                'i.obat_id', 'i.expired_date', 'o.id as valid_obat', 'r.id as report_id',
                'r.nomor_lplpo', 'r.tanggal', 'f.id as faskes_id', 'f.kode_sarana', 'f.nama_pkm',
            ])
            ->chunkById(500, function ($rows) use (
                &$identities, &$reportTargets, &$uniqueReportTargets, &$seen, &$wrong, &$uniqueNames
            ) {
                foreach ($rows as $row) {
                    $seen++;
                    if (!$row->item_id || !$row->report_id || !$row->faskes_id || !$row->valid_obat) {
                        $this->fail("Relasi tidak lengkap: raw ID {$row->raw_id}");
                    }

                    $payload = json_decode($row->payload, true, 512, JSON_THROW_ON_ERROR);
                    if (!is_array($payload)) {
                        $this->fail("Payload invalid: raw ID {$row->raw_id}");
                    }
                    $identity = BekasiFaskesIdentity::attributes($payload);
                    $hash = $identity['identity_hash'];
                    // The latest raw ID provides a display name; normalized identity remains stable.
                    $identities[$hash] = $identity;
                    $uniqueNames[$identity['nama_pkm_normalized']] = true;

                    if (($payload['nomor_lplpo'] ?? null) !== $row->nomor_lplpo
                        || ($payload['tanggal'] ?? null) !== $row->tanggal) {
                        $this->fail("Nomor/tanggal report berbeda dari raw ID {$row->raw_id}");
                    }
                    if (($payload['expired_date'] ?? null) !== $row->expired_date) {
                        $this->fail("Expired date berbeda dari raw ID {$row->raw_id}");
                    }

                    // report_id and drug_id remain unchanged => existing item hash must already be valid.
                    $expectedItemHash = hash('sha256', json_encode([
                        'drug' => (int) $row->obat_id,
                        'expired' => $row->expired_date,
                        'report' => (int) $row->report_id,
                    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
                    if ($row->item_hash !== $expectedItemHash) {
                        $this->fail("Item hash tidak sesuai: item ID {$row->item_id}");
                    }

                    $reportId = (int) $row->report_id;
                    if (isset($reportTargets[$reportId]) && $reportTargets[$reportId] !== $hash) {
                        $this->fail("Report ID {$reportId} berisi beberapa identitas; perlu review split.");
                    }
                    $reportTargets[$reportId] = $hash;
                    $key = $this->reportKey($hash, $row->nomor_lplpo, $row->tanggal);
                    if (isset($uniqueReportTargets[$key]) && $uniqueReportTargets[$key] !== $reportId) {
                        $this->fail("Beberapa laporan menuju identitas/nomor/tanggal yang sama; perlu review merge.");
                    }
                    $uniqueReportTargets[$key] = $reportId;

                    if (BekasiFaskesIdentity::hash($row->kode_sarana, $row->nama_pkm) !== $hash) {
                        $wrong++;
                    }
                }
            }, 'raw.id', 'raw_id');

        if ($seen !== $rawCount || count($reportTargets) !== $existingReports->count()) {
            $this->fail('Ada raw atau report yang tidak tercakup; tidak ada perubahan.');
        }
        foreach ($old as $hash => $row) {
            if (!isset($identities[$hash])) {
                $this->fail("Faskes ID {$row->id} tidak didukung raw; review dahulu.");
            }
        }

        $moves = 0;
        foreach ($reportTargets as $id => $hash) {
            $report = $existingReports->get($id);
            $target = $old[$hash] ?? null;
            if ($target && (int) $report->faskes_id === (int) $target->id) {
                continue;
            }
            $moves++;
            if ($target) {
                $key = $this->reportKey((int) $target->id, $report->nomor_lplpo, $report->tanggal);
                if (isset($occupied[$key]) && $occupied[$key] !== $id) {
                    $this->fail("Tujuan report ID {$id} sudah ditempati report lain; review constraint unik.");
                }
            }
        }

        // Preview auto-matching using the same normalizer and master scope.
        $masters = DB::table('master_faskes')->where('kodeKabupaten', '3275')->where('typeFaskes', 1)
            ->get(['kodeFaskes', 'namaFaskes'])
            ->groupBy(fn ($m) => BekasiFaskesIdentity::normalizeName($m->namaFaskes));
        $matched = $unmatched = $ambiguous = $manual = 0;
        $mapped = $invalidMapping = $autoMappingNeedsReview = 0;
        $validMasterCodes = $masters->flatten(1)->pluck('kodeFaskes')->map(fn ($code) => (string) $code)->all();
        $review = [];
        foreach ($identities as $hash => $identity) {
            $oldRow = $old[$hash] ?? null;
            if ($oldRow && $oldRow->kodeMasterFaskes !== null) {
                $mapped++;
                if (!in_array((string) $oldRow->kodeMasterFaskes, $validMasterCodes, true)) {
                    $invalidMapping++;
                }
            }
            if ($oldRow && (bool) $oldRow->mapping_manual) {
                $manual++;
                continue;
            }

            $candidates = $masters->get($identity['nama_pkm_normalized'], collect());
            $n = $candidates->count();
            if ($oldRow && $oldRow->kodeMasterFaskes !== null
                && ($n !== 1 || (string) $oldRow->kodeMasterFaskes !== (string) $candidates->first()->kodeFaskes)) {
                $autoMappingNeedsReview++;
            }
            if ($n === 1) {
                $matched++;
            } else {
                $n === 0 ? $unmatched++ : $ambiguous++;
                $review[] = [$identity['kode_sarana'], $identity['nama_pkm'], $n === 0 ? 'UNMATCHED' : 'AMBIGUOUS'];
            }
        }

        return [
            'summary' => [
                'raw' => $rawCount, 'items' => $itemCount, 'stocks' => $stockCount,
                'faskes_before' => count($old), 'faskes_target' => count($identities),
                'unique_pkm_names' => count($uniqueNames), 'legacy_faskes' => $legacy,
                'new_faskes' => count($identities) - count($old),
                'reports' => $existingReports->count(), 'report_moves' => $moves,
                'wrong_raw_relations' => $wrong, 'auto_match' => $matched,
                'unmatched' => $unmatched, 'ambiguous' => $ambiguous, 'manual_kept' => $manual,
                'mapped_existing' => $mapped, 'invalid_master_code' => $invalidMapping,
                'auto_mapping_needs_review' => $autoMappingNeedsReview,
                'review' => $review,
            ],
            'old' => $old,
            'identities' => $identities,
            'report_targets' => $reportTargets,
        ];
    }

    private function reportKey(int|string $faskes, string $number, string $date): string
    {
        return json_encode([$faskes, $number, $date], JSON_THROW_ON_ERROR);
    }

    /** Snapshot complete protected records, not just totals. */
    private function fingerprints(): array
    {
        $result = [];
        foreach (self::PROTECTED_TABLES as $name) {
            $hash = hash_init('sha256');
            $this->table($name)->chunkById(500, function ($rows) use ($hash) {
                foreach ($rows as $row) {
                    hash_update($hash, json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) . "\n");
                }
            });
            $result[$name] = hash_final($hash);
        }
        return $result;
    }

    public function rebuild(): array
    {
        if (!Schema::hasColumns('bekasi_lplpo_faskes', ['identity_hash', 'nama_pkm_normalized'])) {
            $this->fail('Migration identitas belum dijalankan.');
        }

        return DB::transaction(function () {
            $plan = $this->plan();
            $fingerprints = $this->fingerprints();
            $ids = [];
            foreach ($plan['identities'] as $hash => $attributes) {
                $old = $plan['old'][$hash] ?? null;
                if ($old === null) {
                    $ids[$hash] = $this->table('faskes')->insertGetId($attributes + [
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    continue;
                }

                $ids[$hash] = (int) $old->id;
                if ($old->identity_hash === null) {
                    // Old automatic mappings may refer to the previous puskesmas using this code.
                    $this->table('faskes')->where('id', $old->id)->update($attributes + [
                        'kodeMasterFaskes' => null, 'mapping_manual' => false,
                        'mapping_manual_at' => null, 'mapping_manual_by' => null, 'updated_at' => now(),
                    ]);
                }
            }

            $moves = 0;
            foreach ($plan['report_targets'] as $id => $hash) {
                $moves += $this->table('reports')->where('id', $id)
                    ->where('faskes_id', '<>', $ids[$hash])
                    ->update(['faskes_id' => $ids[$hash], 'updated_at' => now()]);
            }
            if ($moves !== $plan['summary']['report_moves']) {
                $this->fail('Jumlah laporan yang dipindah tidak sesuai rencana.');
            }

            // Automatic name mapping from the current master; no fuzzy or guessed mapping.
            $mapping = $this->mapping->sync(true, false);
            $after = $this->verify();
            if ($fingerprints !== $this->fingerprints()) {
                $this->fail('Data protected berubah; transaksi dibatalkan.');
            }

            return ['before' => $plan['summary'], 'after' => $after, 'mapping' => $mapping];
        });
    }

    public function verify(): array
    {
        BekasiFaskesIdentity::assertReady();
        $summary = $this->inspect();
        if ($summary['new_faskes'] !== 0 || $summary['legacy_faskes'] !== 0
            || $summary['report_moves'] !== 0 || $summary['wrong_raw_relations'] !== 0) {
            $this->fail('Rekonstruksi belum konsisten. Jalankan --dry-run untuk diagnosis.');
        }
        return $summary;
    }
}
