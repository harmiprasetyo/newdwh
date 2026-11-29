<?php
namespace App\Services\Fhir;

class FhirClient
{
    public function __construct(private FhirApiClient $fhirApi) {}

    public function searchPatient($identifier, $searchType = 'nik')
    {
        $identifierSystem = $searchType === 'nik_ibu'
            ? 'https://fhir.kemkes.go.id/id/nik-ibu'
            : 'https://fhir.kemkes.go.id/id/nik';
        $data = $this->fhirApi->get('Patient', [
            'identifier' => $identifier, '_count' => 100,
        ])->json();
        return ['resource' => $data, 'identifier' => $identifier,
            'identifier_system' => $identifierSystem];
    }

    public function getOrganization($id)
    {
        return $this->fhirApi->get('Organization/' . $id)->json();
    }

    public function encounter($pid)
    {
        return $this->getEncounterByPatient($pid);
    }

    public function getEncounterByPatient($patientId)
    {
        return $this->fhirApi->get('Encounter', [
            'patient' => $patientId, '_count' => 100,
        ])->json();
    }

    public function getEncounterByID($encounterID)
    {
        return $this->fhirApi->get('Encounter/' . $encounterID)->json();
    }

    public function getImmunizationByPatient($patientId)
    {
        return $this->fhirApi->get('Immunization', ['patient' => $patientId])->json();
    }
}
