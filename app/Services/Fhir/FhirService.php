<?php
namespace App\Services\Fhir;

class FhirService
{
    public function __construct(private FhirApiClient $fhirApi) {}

    public function getPatient($nik)
    {
        return $this->fhirApi->get('Patient', ['identifier' => $nik])->json();
    }

    public function getObservation($patientId, $encounterId)
    {
        return $this->fhirApi->get('Observation', [
            'patient' => $patientId, 'encounter' => $encounterId,
        ])->json();
    }

    public function getCondition($encounterId)
    {
        return $this->fhirApi->get('Condition', ['encounter' => $encounterId])->json();
    }
}
