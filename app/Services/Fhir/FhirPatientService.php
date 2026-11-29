<?php
namespace App\Services\Fhir;

use App\Models\FhirPatient;
use App\Models\Fhir\FhirEncounter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Models\Fhir\FhirCondition;
use App\Models\Fhir\FhirProcedure;
use App\Models\Fhir\FhirImmunization;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;
use Throwable;

use RuntimeException;

class FhirPatientService
{
    protected string $server;

    public function __construct(
        protected FhirPatientMapper $mapper,
        private FhirApiClient $fhirApi
    ) {
        $this->server = rtrim(trim((string) config('fhir.base_url')), '/');
    }

    protected function request(string $url): array
    {
        return $this->fhirApi->getPage($url)->json();
    }

    protected function normalizeNextUrl(string $url, ?string $currentUrl = null): string
    {
        return $this->fhirApi->normalizePageUrl($url, $currentUrl);
    }

    /**
     * Mengambil dan menyimpan satu halaman Patient.
     */
    public function syncNextPage(): array
    {
        $state = DB::table('fhir_sync_states')
            ->where('resource_type', 'Patient')
            ->first();

        $baseUrl = $this->server . '/Patient';

        if ($state && $state->next_url) {
            $url = $this->normalizeNextUrl(
                $state->next_url
            );
        } else {
            $url = $baseUrl . '?' . http_build_query([
                '_count' => (int) config(
                    'fhir.patient_page_size',
                    100
                ),
            ]);
        }

        $bundle = $this->request($url);

        if (($bundle['resourceType'] ?? null) !== 'Bundle') {
            throw new RuntimeException(
                'Respons FHIR bukan Bundle yang valid.'
            );
        }

        $entries = $bundle['entry'] ?? [];
        $rows = [];

        foreach ($entries as $entry) {
            $patient = $entry['resource'] ?? [];

            if (($patient['resourceType'] ?? null) !== 'Patient') {
                continue;
            }

            if (empty($patient['id'])) {
                continue;
            }

            $row = $this->mapper->map($patient);

            if (empty($row['fhir_id'])) {
                throw new RuntimeException(
                    'Mapper Patient tidak menghasilkan fhir_id.'
                );
            }

            $rows[] = $row;
        }

        $nextUrl = null;

        foreach ($bundle['link'] ?? [] as $link) {
            if (($link['relation'] ?? null) === 'next') {
                $nextUrl = $this->normalizeNextUrl(
                    (string) ($link['url'] ?? ''),
                    $url
                );

                break;
            }
        }

        DB::transaction(function () use ($rows, $nextUrl) {
            foreach (array_chunk($rows, 100) as $chunk) {
                if (empty($chunk)) {
                    continue;
                }

                $updateColumns = array_values(array_diff(
                    array_keys($chunk[0]),
                    ['fhir_id', 'created_at']
                ));

                FhirPatient::upsert(
                    $chunk,
                    ['fhir_id'],
                    $updateColumns
                );
            }

            DB::table('fhir_sync_states')->updateOrInsert(
                ['resource_type' => 'Patient'],
                [
                    'next_url' => $nextUrl,
                    'last_completed_at' => $nextUrl
                        ? null
                        : now(),
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );
        });

        return [
            'received' => count($entries),
            'saved' => count($rows),
            'next_page' => $nextUrl !== null,
        ];
    }
}
