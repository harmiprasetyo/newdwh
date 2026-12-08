<?php
namespace App\Services\Dashboard\KohortBayi;

class ImmunizationService
{
    public function map(iterable $records, string $birthDate, string $end): array
    {
        $result = [];
        foreach ($records as $record) {
            if ($record->status !== 'completed' || !$record->occurrence_datetime) continue;
            $date = substr($record->occurrence_datetime, 0, 10);
            if ($date < $birthDate || $date >= $end) continue;
            if ($record->vaccine_code_system !== 'http://sys-ids.kemkes.go.id/kfa') continue;
            $type = config('kohort_bayi.vaccines')[$record->vaccine_code] ?? null;
            $protocol = json_decode($record->protocol_applied ?? '[]', true);
            $doses = array_unique(array_filter(array_column(is_array($protocol) ? $protocol : [], 'doseNumberPositiveInt'), 'is_int'));
            $dose = count($doses) === 1 ? reset($doses) : null;
            // VG89 dipakai untuk POLIO dan IPV pada dump; jangan hanya mengandalkan kode.
            if ($type === 'polio') {
                $display = strtoupper(trim($record->vaccine_display ?? ''));
                $type = $display === 'IPV' ? 'ipv' : ($display === 'POLIO' ? 'polio' : null);
            }
            if ($type === 'hb') {
                // Kandidat HB-0: tanggal lahir dan dosis pertama, bukan semua vaksin HBV.
                $key = $date === $birthDate && $dose === 1 ? 'hb0' : null;
            } elseif ($type === 'bcg') {
                $key = 'bcg';
            } else {
                $key = $type && $dose ? $type.$dose : null;
            }
            if ($key && isset(config('kohort_bayi.vaccine_columns')[$key])) {
                $result[$key][] = $date;
            }
        }
        foreach ($result as $key => $dates) {
            $dates = array_unique($dates); sort($dates);
            $result[$key] = implode("\n", $dates);
        }
        $required = config('kohort_bayi.idl');
        $count = count(array_intersect($required, array_keys($result)));
        $result['idl'] = $count === count($required) ? 'V (berdasarkan template)' : $count.'/'.count($required).' tercatat';
        return $result;
    }
}
