<?php

namespace App\Services\NewLplpo;

use Illuminate\Validation\ValidationException;

final class BekasiEssentialStockRules
{
    public const MIN_YEAR = 2000;
    public const MAX_YEAR = 2100;

    public static function thresholds(array $input): array
    {
        foreach (['stok_minimal', 'stok_optimum'] as $key) {
            // Never convert through float: DECIMAL(20,4).
            if (!isset($input[$key]) || !is_string($input[$key])
                || !preg_match('/^\d{1,16}(?:\.\d{1,4})?$/D', $input[$key])) {
                throw ValidationException::withMessages([
                    $key => 'Masukkan angka nonnegatif, maksimal 16 digit sebelum titik dan 4 digit desimal.',
                ]);
            }
        }

        if (BekasiQuantityMath::compare($input['stok_minimal'], $input['stok_optimum']) > 0) {
            throw ValidationException::withMessages([
                'stok_optimum' => 'Stok optimum tidak boleh lebih kecil dari stok minimal.',
            ]);
        }

        return [
            'stok_minimal' => $input['stok_minimal'],
            'stok_optimum' => $input['stok_optimum'],
            'obat_esensial' => (bool) $input['obat_esensial'],
            'obat_formularium_puskesmas' => (bool) $input['obat_formularium_puskesmas'],
        ];
    }
}
