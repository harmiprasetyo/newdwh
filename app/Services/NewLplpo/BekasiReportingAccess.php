<?php

namespace App\Services\NewLplpo;

use Illuminate\Support\Collection;

final class BekasiReportingAccess
{
    public const GROUP_ADMIN = 1;
    public const GROUP_DINKES = 2;
    public const GROUP_FASKES = [3, 5];

    public function __construct(private BekasiReportingDashboardService $catalog)
    {
    }

    private function attribute(object $user, string $name): string
    {
        $field = config('bekasi_reporting.user_fields.' . $name);
        if (!is_string($field) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $field)) {
            return '';
        }
        $value = $user->{$field} ?? null;

        return is_string($value) || is_int($value) ? trim((string) $value) : '';
    }

    /**
     * Authoritative scope comes only from authenticated user assignments.
     * No request-supplied geography or master code is trusted.
     */
    public function scope(?object $user, ?string $requested = null): array
    {
        abort_unless($user, 403);
        $role = (int) ($user->groupid ?? 0);
        abort_unless(in_array($role, [1, 2, 3, 5], true), 403, 'Grup tidak diizinkan mengakses LPLPO Bekasi.');

        $masters = $this->catalog->masters()->keyBy(fn ($r) => (string) $r->kodeFaskes);
        return self::resolve(
            $role,
            $this->attribute($user, 'province'),
            $this->attribute($user, 'city'),
            $this->attribute($user, 'faskes'),
            $requested,
            $masters
        );
    }

    // The catalogue is sourced only from current master-faskes for 32/3275.
    // Separate policy logic for deterministic testing without database access.
    public static function resolve(
        int $role, string $province, string $city, string $own, ?string $requested, Collection $masters
    ): array {
        abort_unless(in_array($role, [1, 2, 3, 5], true), 403);

        if ($role === self::GROUP_DINKES) {
            // Dinkes is allowed all Puskesmas IN THE ASSIGNED CITY only.
            abort_unless($city === BekasiReportingPreviewRules::CITY
                && ($province === '' || $province === BekasiReportingPreviewRules::PROVINCE),
                403, 'Akun Dinas Kesehatan belum ditugaskan ke Kota Bekasi.');
        }

        if (in_array($role, self::GROUP_FASKES, true)) {
            abort_unless($own !== '' && $masters->has($own)
                && ($city === '' || $city === BekasiReportingPreviewRules::CITY)
                && ($province === '' || $province === BekasiReportingPreviewRules::PROVINCE),
                403, 'Penugasan master faskes Kota Bekasi belum valid.');
            abort_unless($requested === null || $requested === '' || $requested === $own, 403,
                'Akses faskes lain tidak diizinkan.');
            $requested = $own;
            $masters = $masters->only([$own]);
        } else {
            abort_unless($requested === null || $requested === '' || $masters->has($requested),
                403, 'Faskes di luar lingkup yang diizinkan.');
        }

        return [
            'role' => $role,
            'locked' => in_array($role, self::GROUP_FASKES, true),
            'selected' => $requested ?? '',
            'masters' => $masters,
            'label' => $requested ? $masters->get($requested)->namaFaskes : 'Kota Bekasi',
        ];
    }
}
