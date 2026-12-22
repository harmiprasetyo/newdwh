<?php

namespace App\Services\NewLplpo;

/**
 * Historical NewLPLPO heatmap thresholds, on percentage surplus over minimum.
 * Exact decimal comparisons; no floating-point calculation of colours.
 */
final class BekasiEssentialHeatmapRules
{
    public const RED = 'RED';
    public const ORANGE = 'ORANGE';
    public const YELLOW = 'YELLOW';
    public const GREEN = 'GREEN';
    public const NO_DATA = 'NO_DATA';
    public const REVIEW = 'REVIEW';
    public const NO_THRESHOLD = 'NO_THRESHOLD';
    public const NOT_ESSENTIAL = 'NOT_ESSENTIAL';

    public const LABELS = [
        self::RED => 'Merah',
        self::ORANGE => 'Oranye',
        self::YELLOW => 'Kuning',
        self::GREEN => 'Hijau',
        self::NO_DATA => 'Data tidak tersedia',
        self::REVIEW => 'Perlu pemeriksaan',
        self::NO_THRESHOLD => 'Stok minimal tidak valid',
        self::NOT_ESSENTIAL => 'Tidak ditetapkan esensial',
    ];

    private static function times(string $quantity, int $multiplier): string
    {
        $sum = '0';
        while ($multiplier > 0) {
            if ($multiplier % 2 === 1) {
                $sum = BekasiQuantityMath::add($sum, $quantity);
            }
            $multiplier = intdiv($multiplier, 2);
            if ($multiplier > 0) {
                $quantity = BekasiQuantityMath::add($quantity, $quantity);
            }
        }

        return $sum;
    }

    /**
     * P = (closing - minimum) / minimum * 100.
     * P < 25, < 35, <= 50, > 50.
     */
    public static function colour(string $closing, string $minimum): string
    {
        if (BekasiQuantityMath::compare($minimum, '0') <= 0) {
            return self::NO_THRESHOLD;
        }

        $scaled = self::times($closing, 100);
        if (BekasiQuantityMath::compare($scaled, self::times($minimum, 125)) < 0) {
            return self::RED;
        }
        if (BekasiQuantityMath::compare($scaled, self::times($minimum, 135)) < 0) {
            return self::ORANGE;
        }
        if (BekasiQuantityMath::compare($scaled, self::times($minimum, 150)) <= 0) {
            return self::YELLOW;
        }

        return self::GREEN;
    }

    /** Unsigned integer magnitude of a decimal with scale 4. */
    private static function digits(string $value): string
    {
        $canonical = BekasiQuantityMath::add($value, '0');
        return ltrim(str_replace(['-', '.'], '', $canonical), '0') ?: '0';
    }

    /** Divide positive integer strings, truncating the quotient. */
    private static function quotient(string $numerator, string $denominator): string
    {
        $remainder = '0';
        $quotient = '';
        foreach (str_split($numerator) as $digit) {
            $remainder = ltrim($remainder . $digit, '0') ?: '0';
            $q = 0;
            while (BekasiQuantityMath::compare($remainder, $denominator) >= 0) {
                $remainder = explode('.', BekasiQuantityMath::add($remainder, '-' . $denominator))[0];
                $q++;
            }
            $quotient .= (string) $q;
        }

        return ltrim($quotient, '0') ?: '0';
    }

    /** Exact ratio displayed at 2 decimals, truncated toward zero. */
    public static function percentage(string $closing, string $minimum): ?string
    {
        if (BekasiQuantityMath::compare($minimum, '0') <= 0) {
            return null;
        }

        $difference = BekasiQuantityMath::add($closing, '-' . $minimum);
        $negative = BekasiQuantityMath::compare($difference, '0') < 0;
        // Multiply ratio by 100 for percentage and a further 100 for 2 decimals.
        $q = self::quotient(self::digits($difference) . '0000', self::digits($minimum));
        $q = str_pad($q, 3, '0', STR_PAD_LEFT);
        $number = substr($q, 0, -2) . '.' . substr($q, -2);

        return $negative && $number !== '0.00' ? '-' . $number : $number;
    }

    public static function formatPercentage(?string $percentage): string
    {
        return $percentage === null ? '—' : str_replace('.', ',', $percentage) . '%';
    }

    /** Only masked monthly rows may be supplied. A missing row is never zero. */
    public static function cell(?array $setting, ?array $monthly, string $unit): array
    {
        $base = [
            'minimum' => $setting['minimum'] ?? null,
            'optimum' => $setting['optimum'] ?? null,
            'closing' => null,
            'percentage' => null,
        ];

        if ($setting === null) {
            return $base + ['status' => self::NOT_ESSENTIAL,
                'reason' => 'Tidak terdaftar sebagai obat esensial pada tahun ini.'];
        }
        if ($monthly === null) {
            return $base + ['status' => self::NO_DATA,
                'reason' => 'Data tidak tersedia pada periode terpilih atau mapping tidak valid.'];
        }
        if (!($monthly['preview'] ?? false)) {
            return $base + ['status' => self::REVIEW,
                'reason' => 'Data rekap belum dapat dihitung (kandidat/ED/laporan atau mapping perlu pemeriksaan).'];
        }
        if ($monthly['satuan'] !== $unit) {
            return $base + ['status' => self::REVIEW,
                'reason' => 'Satuan pada data rekap berbeda dari master obat.'];
        }

        $closing = $monthly['values']['ALL']['closing'] ?? null;
        if ($closing === null) {
            return $base + ['status' => self::NO_DATA,
                'reason' => 'Sisa stok salah satu sumber belum tersedia; tidak dianggap nol.'];
        }

        // DB decimals and existing exact quantity service supply strings.
        try {
            $closing = BekasiQuantityMath::add((string) $closing, '0');
            $minimum = (string) $setting['minimum'];
            $status = self::colour($closing, $minimum);
            $base['closing'] = $closing;
            $base['percentage'] = self::percentage($closing, $minimum);

            return $base + [
                'status' => $status,
                'reason' => $status === self::NO_THRESHOLD
                    ? 'Stok minimal harus lebih dari nol untuk menghitung persentase.'
                    : (BekasiQuantityMath::compare($closing, '0') < 0
                        ? 'Sisa terhitung negatif; perlu pemeriksaan data.' : null),
            ];
        } catch (\InvalidArgumentException $e) {
            return $base + ['status' => self::REVIEW, 'reason' => 'Format kuantitas tidak valid.'];
        }
    }
}
