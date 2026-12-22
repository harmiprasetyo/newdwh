<?php

namespace App\Services\NewLplpo;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Throwable;

class BekasiImportService
{
    private bool $ready = false;

    public function __construct(private BekasiSnapshotService $snapshots)
    {
    }

    private const STOCK_FIELDS = [
        'RUTIN' => ['stok_awal_rutin', 'penerimaan_rutin_pkd', 'penggunaan_rutin'],
        'PROGRAM' => ['stok_awal_program', 'penerimaan_program', 'penggunaan_program'],
        'JKN' => ['stok_awal_jkn', 'penerimaan_jkn', 'penggunaan_jkn'],
    ];

    private function table(string $name)
    {
        return DB::table('bekasi_lplpo_' . $name);
    }

    private function hash(array $data): string
    {
        // Keep legacy hash encoding unchanged: raw deduplication and item hashes depend on it.
        ksort($data);
        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    private function id(string $table, array $key, array $values = []): int
    {
        $existing = $this->table($table)->where($key)->value('id');
        if ($existing !== null) {
            $this->table($table)->where('id', $existing)->update($values + ['updated_at' => now()]);
            return (int) $existing;
        }

        return (int) $this->table($table)->insertGetId($key + $values + [
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function ensureReady(): void
    {
        if (!$this->ready) {
            BekasiFaskesIdentity::assertReady();
            $this->ready = true;
        }
    }

    public function fetch(string $start, string $end, int $page, int $limit): array
    {
        $url = config('services.lplpo.url');
        if (!is_string($url) || parse_url($url, PHP_URL_SCHEME) !== 'https'
            || parse_url($url, PHP_URL_HOST) !== 'sipo.bekasikota.go.id') {
            throw new RuntimeException('Endpoint SIPO HTTPS tidak valid.');
        }

        $headers = array_filter([
            'X-API-KEY' => config('services.lplpo.api_key'),
            'Cookie' => config('services.lplpo.cookie'),
        ]);
        $timeout = max(1, (int) config('services.lplpo.timeout', 60));
        $connectTimeout = max(1, min($timeout, (int) config('services.lplpo.connect_timeout', 30)));

        try {
            $response = Http::acceptJson()
                ->withHeaders($headers)
                ->withoutRedirecting()
                ->connectTimeout($connectTimeout)
                ->timeout($timeout)
                ->get($url, [
                    'start_date' => $start, 'end_date' => $end, 'page' => $page, 'limit' => $limit,
                ]);
        } catch (Throwable $e) {
            throw new RuntimeException("Gagal mengambil data SIPO API pada halaman {$page}.", 0, $e);
        }

        if (!$response->successful()) {
            throw new RuntimeException('SIPO HTTP ' . $response->status() . " pada halaman {$page}.");
        }

        $json = $response->json();
        if (!is_array($json)) {
            throw new RuntimeException('Response bukan JSON array/object.');
        }
        $rows = $json['data'] ?? $json;
        if (!is_array($rows) || !array_is_list($rows)) {
            // Retain support for numeric-key arrays from the previous implementation.
            if (!is_array($rows) || array_filter(array_keys($rows), fn ($key) => !is_int($key))) {
                throw new RuntimeException('Format response SIPO tidak valid.');
            }
        }

        return array_values($rows);
    }

    private function validateRow(array $row, string $start, string $end): void
    {
        $rules = [];
        foreach (['smiley_kode_sarana', 'smiley_nama_fasyankes', 'nama_pkm', 'nomor_lplpo', 'nama_obat', 'satuan'] as $field) {
            $rules[$field] = 'required|string|max:255';
        }

        $rules['tanggal'] = 'required|date_format:Y-m-d|after_or_equal:' . $start . '|before_or_equal:' . $end;
        $rules['kode_obat_kfa'] = 'nullable|string|max:255';
        $rules['expired_date'] = 'nullable|date_format:Y-m-d';

        foreach (array_merge(['stok_optimum', 'permintaan'], ...array_values(self::STOCK_FIELDS)) as $field) {
            $rules[$field] = ['present', 'nullable', 'regex:/^-?\d{1,16}(\.\d{1,4})?$/'];
        }

        Validator::make($row, $rules)->validate();
    }

    /** Caller runs this within a page or fixture transaction and the global import lock. */
    public function importRow(array $row, string $start, string $end): void
    {
        // Local fixture remains supported, but is not an API snapshot.
        $this->importRowAndGetRawId($row, $start, $end);
    }

    private function importRowAndGetRawId(array $row, string $start, string $end): int
    {
        $this->ensureReady();
        $this->validateRow($row, $start, $end);
        $facility = BekasiFaskesIdentity::attributes($row);

        $hash = $this->hash($row);
        $raw = $this->table('raw')->where('payload_hash', $hash)->first();

        if ($raw) {
            $this->table('raw')->where('id', $raw->id)->update([
                'last_seen_at' => now(), 'updated_at' => now(),
            ]);
            return (int) $raw->id;
        }

        $rawId = $this->table('raw')->insertGetId([
            'payload_hash' => $hash,
            'payload' => json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'first_seen_at' => now(), 'last_seen_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        // IMPORTANT: code alone is not unique. Do not update master mapping fields here.
        $faskes = $this->id('faskes', ['identity_hash' => $facility['identity_hash']], $facility);
        $unit = $this->id('satuan', ['nama_satuan' => trim($row['satuan'])]);
        $kfa = trim($row['kode_obat_kfa'] ?? '') ?: null;
        $drugHash = $this->hash([
            'kfa' => $kfa, 'name' => $kfa ? null : mb_strtolower(trim($row['nama_obat'])), 'unit' => $unit,
        ]);
        $drug = $this->id('obat', ['identity_hash' => $drugHash], [
            'kode_obat_kfa' => $kfa, 'nama_obat' => $row['nama_obat'], 'satuan_id' => $unit,
        ]);
        $report = $this->id('reports', [
            'faskes_id' => $faskes, 'nomor_lplpo' => $row['nomor_lplpo'], 'tanggal' => $row['tanggal'],
        ]);
        $identity = $this->hash([
            'report' => $report, 'drug' => $drug, 'expired' => $row['expired_date'] ?? null,
        ]);
        $item = $this->id('items', ['raw_id' => $rawId], [
            'report_id' => $report, 'obat_id' => $drug, 'identity_hash' => $identity,
            'expired_date' => $row['expired_date'] ?? null,
            'stok_optimum' => $row['stok_optimum'], 'permintaan' => $row['permintaan'],
        ]);

        foreach (self::STOCK_FIELDS as $code => $fields) {
            $source = $this->id('sources', ['kode' => $code], ['nama' => $code]);
            $this->id('stocks', ['item_id' => $item, 'source_id' => $source], array_combine(
                ['stok_awal', 'penerimaan', 'penggunaan'],
                array_map(fn ($field) => $row[$field], $fields)
            ));
        }

        return (int) $rawId;
    }

    public function run(string $start, string $end, int $budget, bool $restart = false): void
    {
        $this->ready = false;
        $this->ensureReady();
        $scope = $start . ':' . $end;
        $limit = max(1, min(100, (int) config('bekasi_lplpo.limit')));
        $runId = $this->snapshots->open($start, $end, $limit, $restart);
        if ($runId === null) {
            return; // Existing completed scope; use explicit restart to capture it.
        }

        for ($i = 0; $i < $budget; $i++) {
            $state = $this->table('sync_states')->where('scope', $scope)->first();
            if ($state->completed_at) {
                return;
            }

            $page = (int) $state->next_page;
            $received = 0;
            try {
                if ($page > (int) config('bekasi_lplpo.max_pages')) {
                    throw new RuntimeException('Batas halaman tercapai.');
                }
                $rows = $this->fetch($start, $end, $page, $limit);
                $received = count($rows);
                $fetchedAt = now()->toDateTimeString();
                if ($received > $limit) {
                    throw new RuntimeException('Jumlah record API melebihi limit.');
                }
                $hash = $this->hash($rows);
                if ($rows && $hash === $state->last_page_hash) {
                    throw new RuntimeException('Halaman berulang; periksa pagination API.');
                }

                DB::transaction(function () use ($rows, $start, $end, $scope, $page, $limit, $hash, $runId, $fetchedAt) {
                    $rawIds = [];
                    foreach ($rows as $index => $row) {
                        try {
                            if (!is_array($row)) {
                                throw new RuntimeException('Record bukan array.');
                            }
                            $rawIds[] = $this->importRowAndGetRawId($row, $start, $end);
                        } catch (Throwable $e) {
                            throw new RuntimeException("Gagal import record index {$index} halaman {$page}.", 0, $e);
                        }
                    }

                    // Raw, normalized rows, all observations, and legacy cursor commit together.
                    $this->snapshots->recordPage($runId, $page, $hash, $rawIds, $fetchedAt);

                    // Page data and cursor commit together.
                    $this->table('sync_states')->where('scope', $scope)->update([
                        'next_page' => $page + 1, 'last_page_hash' => $hash,
                        'completed_at' => count($rows) < $limit ? now() : null, 'updated_at' => now(),
                    ]);
                    $this->table('sync_logs')->insert([
                        'scope' => $scope, 'page' => $page, 'status' => 'success',
                        'rows' => count($rows), 'created_at' => now(), 'updated_at' => now(),
                    ]);
                });
            } catch (Throwable $e) {
                // Do not log credentials or the full API response.
                try {
                    $this->table('sync_logs')->insert([
                        'scope' => $scope, 'page' => $page, 'status' => 'failed', 'rows' => $received,
                        'message' => get_class($e) . ': import gagal; lihat output command untuk detail.',
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                } catch (Throwable $logError) {
                    // Keep the original error if the database is unavailable.
                }

                throw new RuntimeException("Import gagal pada halaman {$page}; cursor tidak maju.", 0, $e);
            }
        }
    }
}
