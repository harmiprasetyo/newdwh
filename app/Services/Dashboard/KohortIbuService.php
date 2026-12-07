<?php
namespace App\Services\Dashboard;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class KohortIbuService
{
    public function candidates(int $year)
    {
        return DB::table('fhir_patient as p')->where('p.gender', 'female')
            ->whereExists(function ($q) use ($year) {
                $q->selectRaw('1')->from('fhir_encounter as e')
                    ->join('fhir_observation as o', function ($j) {
                        $j->on('o.fhir_encounter_id', '=', 'e.fhir_id')
                          ->on('o.fhir_patient_id', '=', 'e.fhir_patient_id');
                    })->whereColumn('e.fhir_patient_id', 'p.fhir_id')
                    ->whereBetween('e.encounter_date', ["$year-01-01", "$year-12-31 23:59:59"])
                    ->where('e.status', 'finished')->whereIn('o.status', ['final','amended','corrected'])
                    ->whereIn('o.code', config('kohort.anc_markers'));
            })->select('p.fhir_id','p.name','p.nik','p.address_line','p.birth_date');
    }

    private function value($o): ?string
    {
        if (!$o) return null;
        if ($o->value_quantity !== null) return rtrim(rtrim((string)$o->value_quantity, '0'), '.') . ' ' . ($o->value_unit ?? '');
        if ($o->value_boolean !== null) return $o->value_boolean ? 'Ya' : 'Tidak';
        return $o->value_display ?? $o->value_string ?? $o->value_datetime ?? $o->value_integer ?? $o->value_code;
    }

    private function values($observations, string $codes): string
    {
        return $observations->whereIn('code', explode('|', $codes))->map(fn($o) => $this->value($o))
            ->filter(fn($v) => $v !== null && $v !== '')->unique()->implode('; ');
    }

    public function rows($patients, int $year): array
    {
        $ids = $patients->pluck('fhir_id')->all();
        $encounters = DB::table('fhir_encounter')->whereIn('fhir_patient_id', $ids)
            ->where('status','finished')->whereBetween('encounter_date',["$year-01-01","$year-12-31 23:59:59"])
            ->orderBy('encounter_date')->orderBy('id')->get()->groupBy('fhir_patient_id');
        $encIds = $encounters->flatten(1)->pluck('fhir_id')->all();
        $obs = DB::table('fhir_observation')->whereIn('fhir_encounter_id',$encIds)
            ->whereIn('status',['final','amended','corrected'])->orderBy('effective_datetime')->orderBy('id')->get()->groupBy('fhir_encounter_id');
        $procedures = DB::table('fhir_procedures')->whereIn('fhir_encounter_id',$encIds)->where('status','completed')->get()->groupBy('fhir_encounter_id');
        $conditions = DB::table('fhir_conditions')->whereIn('fhir_encounter_id',$encIds)->get()->groupBy('fhir_encounter_id');
        $vaccines = DB::table('fhir_immunizations')->whereIn('fhir_encounter_id',$encIds)->where('status','completed')->whereIn('vaccine_code',['93006992','VG139'])->get()->groupBy('fhir_encounter_id');
        $rows = [];
        foreach ($patients as $patient) {
            $visits = $encounters->get($patient->fhir_id, collect());
            // Jangan menggabungkan episode berbeda. Encounter tanpa episode dipisahkan.
            $episodes = $visits->groupBy(fn($e) => trim((string)$e->episode_of_care_id) !== '' ? 'episode:'.$e->episode_of_care_id : 'encounter:'.$e->fhir_id);
            foreach ($episodes as $key => $episode) {
                $all = collect(); $months = array_fill(1,12,[]); $actions=[]; $diagnoses=[]; $td=[]; $education=[]; $pnc=[];
                foreach ($episode as $e) {
                    $o = $obs->get($e->fhir_id,collect())->where('fhir_patient_id',$patient->fhir_id);
                    $all = $all->concat($o);
                    $date = Carbon::parse($e->encounter_date);
                    if ($o->whereIn('code',config('kohort.anc_markers'))->isNotEmpty()) {
                        $parts=[];
                        foreach(config('kohort.anc') as $label=>$code) {
                            $v=$this->values($o,$code); if($v !== '') $parts[]="$label: $v";
                        }
                        $months[$date->month][]=$date->format('d/m/Y').' | '.implode(', ',$parts);
                    }
                    $parts=[];
                    foreach(config('kohort.pnc') as $label=>$code) {
                        $v=$this->values($o,$code); if($v !== '') $parts[]="$label: $v";
                    }
                    if($parts) $pnc[]=$date->format('d/m/Y').' | '.implode(', ',$parts);
                    foreach($procedures->get($e->fhir_id,collect())->where('fhir_patient_id',$patient->fhir_id) as $pr) {
                        $label=($pr->performed_datetime ?? $pr->performed_start ?? 'Tanggal tidak tersedia').' '.$pr->code_display;
                        $actions[]=$label;
                        if(in_array($pr->code,['61310001','ED000010','ED000008','408988007'],true)) $education[]=$label;
                    }
                    foreach($conditions->get($e->fhir_id,collect())->where('fhir_patient_id',$patient->fhir_id) as $c) {
                        if(!in_array($c->verification_status,['refuted','entered-in-error'],true)) $diagnoses[]=$c->code.' '.$c->code_display;
                    }
                    foreach($vaccines->get($e->fhir_id,collect())->where('fhir_patient_id',$patient->fhir_id) as $v) $td[]=$v->occurrence_datetime.' '.$v->vaccine_display;
                }
                if($all->whereIn('code',config('kohort.anc_markers'))->isEmpty()) continue;
                $r=['nama'=>$patient->name,'nik'=>$patient->nik,'alamat'=>$patient->address_line,'episode'=>$key,'usia'=>$patient->birth_date ? Carbon::parse($patient->birth_date)->diffInYears(Carbon::parse($episode->first()->encounter_date)) : null];
                foreach(config('kohort.fields') as $field=>$codes) {
                    $source=$field==='hb' ? $all->filter(fn($o)=>stripos((string)$o->code_display,'Hemoglobin [Mass/volume] in Blood')!==false) : $all;
                    if($field==='lila') $source=$source->where('code',$codes)->filter(fn($o)=>$this->value($o)!==null)->take(1);
                    $r[$field]=$this->values($source,$codes);
                }
                foreach($months as $m=>$entries) $r['m'.$m]=implode("\n",$entries);
                $r['td']=implode("\n",array_unique($td)); $r['konseling']=implode("\n",array_unique($education));
                $r['diagnosis']=implode("\n",array_unique($diagnoses)); $r['tindakan']=implode("\n",array_unique($actions)); $r['pnc']=implode("\n",$pnc);
                $rows[]=$r;
            }
        }
        return $rows;
    }
}
