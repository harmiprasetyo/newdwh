<?php
namespace App\Services\Dashboard\KohortBayi;

use Laravolt\Indonesia\Models\Province;
use Laravolt\Indonesia\Models\City;
use Laravolt\Indonesia\Models\District;
use Laravolt\Indonesia\Models\Village;
use Illuminate\Validation\ValidationException;

class RegionService
{
    // Gunakan kode domisili FHIR, bukan lokasi fasilitas pelayanan.
    public function resolve(array $input): array
    {
        $levels = [
            'province_code' => Province::class,
            'city_code' => City::class,
            'district_code' => District::class,
            'village_code' => Village::class,
        ];
        $selected = [];
        $options = [];
        $parent = null;
        foreach ($levels as $key => $model) {
            $code = (string) ($input[$key] ?? '');
            $options[$key] = collect();
            if ($parent === null || isset($selected[$parent])) {
                $query = $model::query();
                if ($parent !== null) {
                    $query->where($parent, $selected[$parent]);
                }
                $options[$key] = $query->orderBy('name')->get(['code', 'name']);
            }
            if ($code !== '') {
                if (!$options[$key]->contains(fn ($item) => (string) $item->code === $code)) {
                    throw ValidationException::withMessages([$key => 'Kode wilayah tidak valid atau tidak sesuai wilayah induk.']);
                }
                $selected[$key] = $code;
            }
            $parent = $key;
        }
        return [$selected, $options];
    }
}
