<?php
namespace App\Services\Dashboard\KohortBayi;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class KohortBayiService
{
    public function __construct(private NeonatalService $neonatal, private ImmunizationService $immunization) {}

    public function patients(int $year, string $search, array $region = [])
    {
        return DB::table('fhir_patient')->where('birth_date','>=', "$year-01-01")
            ->where('birth_date','<', ($year+1).'-01-01')
            ->where('birth_date','<=', now()->toDateString())
            ->when($search !== '', fn ($q) => $q->where('name','like','%'.$search.'%'))
            ->when($region, function ($query) use ($region) {
                foreach ($region as $column => $code) {
                    $query->where($column, $code);
                }
            })
            ->orderBy('name')->orderBy('id')->paginate(25)->withQueryString();
    }

    public function rows($patients, int $year): array
    {
        $ids = $patients->pluck('fhir_id')->all();
        if (!$ids) return [];
        $end = ($year+2).'-01-01';
        $encounters = DB::table('fhir_encounter')->whereIn('fhir_patient_id',$ids)
            ->where('status','finished')->where('encounter_date','>=',"$year-01-01")
            ->where('encounter_date','<',$end)->orderBy('encounter_date')->orderBy('id')->get()->groupBy('fhir_patient_id');
        $obs = DB::table('fhir_observation')->whereIn('fhir_patient_id',$ids)
            ->whereIn('status',['final','amended','corrected'])
            ->whereIn('code',array_values(config('kohort_bayi.observation')))
            ->where('code_system','http://loinc.org')->orderBy('effective_datetime')->orderBy('id')
            ->get(['fhir_patient_id','fhir_encounter_id','code','value_quantity','value_unit','value_json','effective_datetime'])->groupBy('fhir_patient_id');
        $procedures = DB::table('fhir_procedures')->whereIn('fhir_patient_id',$ids)
            ->where('status','completed')->whereIn('code',config('kohort_bayi.procedures'))
            ->get(['fhir_patient_id','fhir_encounter_id','code_display'])->groupBy('fhir_patient_id');
        $conditions = DB::table('fhir_conditions')->whereIn('fhir_patient_id',$ids)
            ->where('verification_status','confirmed')->get(['fhir_patient_id','fhir_encounter_id','code_display'])->groupBy('fhir_patient_id');
        $vaccines = DB::table('fhir_immunizations')->whereIn('fhir_patient_id',$ids)
            ->where('status','completed')->where('occurrence_datetime','<',$end)
            ->get(['fhir_patient_id','status','occurrence_datetime','vaccine_code_system','vaccine_code','vaccine_display','protocol_applied'])->groupBy('fhir_patient_id');
        $mothers = DB::table('fhir_patient')->whereIn('nik',$patients->pluck('nik_ibu')->filter()->unique()->values()->all())
            ->where('gender','female')->get(['nik','name','birth_date'])->groupBy('nik');
        $rows = [];
        foreach ($patients as $patient) {
            $id = $patient->fhir_id;
            $observations = $obs->get($id, collect());
            $birth = $patient->birth_date;
            $mother = $mothers->get($patient->nik_ibu, collect());
            $row = [
                'nik'=>$patient->nik, 'name'=>$patient->name, 'dob'=>$birth,
                'sex'=>['male'=>'L','female'=>'P'][$patient->gender] ?? null,
                'parents'=>$mother->count() === 1 && $mother->first()->birth_date && $mother->first()->birth_date < $birth ? 'Ibu: '.$mother->first()->name : null,
                'address'=>implode(', ',array_filter([$patient->address_line,$patient->village_name,$patient->district_name,$patient->rt ? 'RT '.$patient->rt : null,$patient->rw ? 'RW '.$patient->rw : null,$patient->phone])),
            ];
            $birthObs = $observations->filter(fn ($o) => $o->effective_datetime && substr($o->effective_datetime,0,10) >= $birth);
            $weight = $this->measurement($birthObs, 'birth_weight', 'g');
            $length = $this->measurement($birthObs, 'birth_length', 'cm');
            $row['birth_size'] = implode("\n",array_filter([$weight !== null ? $weight.' g'.($weight < 2500 ? ' (BBLR)' : '') : null,$length !== null ? $length.' cm' : null]));
            $times = $birthObs->where('code',config('kohort_bayi.observation.birth_time'))->pluck('value_json')->map(fn ($v)=>json_decode($v ?? 'null',true))->filter(fn ($v)=>is_string($v))->unique();
            $time = $times->count() === 1 ? $times->first() : null;
            $byEncounter = $observations->groupBy('fhir_encounter_id');
            $proc = $procedures->get($id,collect())->groupBy('fhir_encounter_id');
            $cond = $conditions->get($id,collect())->groupBy('fhir_encounter_id');
            foreach ($encounters->get($id,collect()) as $visit) {
                $date = substr($visit->encounter_date,0,10);
                if ($date < $birth || $date > now()->toDateString()) continue;
                $items = $byEncounter->get($visit->fhir_id,collect());
                $bb = $this->measurement($items,'weight','kg');
                $pb = $this->measurement($items,'length','cm');
                $lines = array_filter([$date, $visit->location ?: $visit->service_provider,
                    $bb !== null ? 'BB: '.$bb.' kg' : null, $pb !== null ? 'PB/TB: '.$pb.' cm' : null,
                    ...$proc->get($visit->fhir_id,collect())->pluck('code_display')->filter()->unique()->all(),
                    ...$cond->get($visit->fhir_id,collect())->pluck('code_display')->filter()->unique()->all()]);
                $text = implode("\n",$lines);
                $key = 'm'.((int)substr($date,0,4)-$year).'_'.(int)substr($date,5,2);
                $this->append($row,$key,$text);
                $kn = $this->neonatal->classify($birth,$time,$visit->encounter_date);
                if ($kn) $this->append($row,$kn,$text);
            }
            $row += $this->immunization->map($vaccines->get($id,collect()),$birth,min($end,now()->addDay()->toDateString()));
            $rows[] = $row;
        }
        if (config('kohort_bayi.debug')) Log::debug('Kohort Bayi register', ['year'=>$year,'patients'=>count($ids),'rows'=>count($rows),'encounters'=>$encounters->sum(fn($g)=>$g->count())]);
        return $rows;
    }

    private function measurement($items, string $key, string $unit): ?float
    {
        $record = $items->where('code',config('kohort_bayi.observation')[$key])->first(fn ($o)=>$o->value_unit === $unit && is_numeric($o->value_quantity) && $o->value_quantity > 0);
        return $record ? (float)$record->value_quantity : null;
    }

    private function append(array &$row, string $key, string $value): void
    {
        $row[$key] = isset($row[$key]) ? $row[$key]."\n────────\n".$value : $value;
    }
}
