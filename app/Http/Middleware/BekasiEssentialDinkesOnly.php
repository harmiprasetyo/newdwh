<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

// Nama kelas lama dipertahankan agar kompatibel dengan patch v1.0.4.1.
// Hak akses terkini: Administrator atau Dinkes Kota Bekasi.
final class BekasiEssentialDinkesOnly
{
    private static function attribute(object $user, string $field): string
    {
        $attribute = config('bekasi_reporting.user_fields.' . $field);
        if (!is_string($attribute) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $attribute)) {
            return '';
        }
        $value = $user->{$attribute} ?? null;
        return is_string($value) || is_int($value) ? trim((string) $value) : '';
    }

    // Same decision for the menu and HTTP access. Existing controller scope
    // still validates the requested Puskesmas against current master data.
    public static function allows(?object $user): bool
    {
        if (!$user) {
            return false;
        }

        $group = (int) ($user->groupid ?? 0);

        if ($group === 1) {
            return true;
        }

        if ($group !== 2) {
            return false;
        }

        $city = self::attribute($user, 'city');
        $province = self::attribute($user, 'province');

        return $city === '3275' && ($province === '' || $province === '32');
    }

    public function handle(Request $request, Closure $next)
    {
        abort_unless(self::allows($request->user()), 403,
            'Pengaturan Stok & Obat Esensial hanya untuk Administrator dan Dinas Kesehatan Kota Bekasi.');
        return $next($request);
    }
}
