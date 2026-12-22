<?php

namespace App\Services\NewLplpo;

use InvalidArgumentException;

/** Exact arbitrary-length signed decimal addition, scale 4, with no ext-bcmath dependency. */
final class BekasiQuantityMath
{
    private static function scaled(string|int $value): array
    {
        if (!preg_match('/^(-?)(\d+)(?:\.(\d{1,4}))?$/D', (string) $value, $m)) {
            throw new InvalidArgumentException('Kuantitas bukan bilangan desimal skala 4.');
        }
        $digits = ltrim($m[2] . str_pad($m[3] ?? '', 4, '0'), '0') ?: '0';
        return [$digits === '0' ? 1 : ($m[1] === '-' ? -1 : 1), $digits];
    }

    private static function magnitudeCompare(string $a, string $b): int
    {
        return strlen($a) === strlen($b) ? (strcmp($a, $b) <=> 0) : (strlen($a) <=> strlen($b));
    }

    private static function addMagnitude(string $a, string $b): string
    {
        $a = strrev($a); $b = strrev($b); $out = ''; $carry = 0;
        for ($i = 0, $n = max(strlen($a), strlen($b)); $i < $n || $carry > 0; $i++) {
            $v = (int) ($a[$i] ?? 0) + (int) ($b[$i] ?? 0) + $carry;
            $out .= (string) ($v % 10); $carry = intdiv($v, 10);
        }
        return ltrim(strrev($out), '0') ?: '0';
    }

    /** a >= b */
    private static function subtractMagnitude(string $a, string $b): string
    {
        $a = strrev($a); $b = strrev($b); $out = ''; $borrow = 0;
        for ($i = 0; $i < strlen($a); $i++) {
            $v = (int) $a[$i] - (int) ($b[$i] ?? 0) - $borrow;
            $borrow = $v < 0 ? 1 : 0;
            $out .= (string) ($v + 10 * $borrow);
        }
        return ltrim(strrev($out), '0') ?: '0';
    }

    private static function unscale(int $sign, string $digits): string
    {
        $digits = str_pad($digits, 5, '0', STR_PAD_LEFT);
        $v = substr($digits, 0, -4) . '.' . substr($digits, -4);
        return $sign < 0 && $v !== '0.0000' ? '-' . $v : $v;
    }

    public static function add(string|int $a, string|int $b): string
    {
        [$sa, $da] = self::scaled($a);
        [$sb, $db] = self::scaled($b);
        if ($sa === $sb) {
            return self::unscale($sa, self::addMagnitude($da, $db));
        }
        return self::magnitudeCompare($da, $db) >= 0
            ? self::unscale($sa, self::subtractMagnitude($da, $db))
            : self::unscale($sb, self::subtractMagnitude($db, $da));
    }

    public static function compare(string|int $a, string|int $b): int
    {
        [$sa, $da] = self::scaled($a);
        [$sb, $db] = self::scaled($b);
        return $sa === $sb ? $sa * self::magnitudeCompare($da, $db) : ($sa <=> $sb);
    }

    public static function strictSum(array $values): ?string
    {
        if ($values === [] || in_array(null, $values, true)) {
            return null;
        }
        $out = '0.0000';
        foreach ($values as $value) {
            $out = self::add($out, $value);
        }
        return $out;
    }

    public static function knownSum(array $values): ?string
    {
        return self::strictSum(array_values(array_filter($values, fn ($x) => $x !== null)));
    }

    public static function format(?string $value): string
    {
        if ($value === null) {
            return '—';
        }
        [$sign, $digits] = self::scaled($value);
        $canonical = self::unscale($sign, $digits);
        [$whole, $fraction] = explode('.', $canonical);
        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $whole);
        $fraction = rtrim($fraction, '0');
        return $whole . ($fraction === '' ? '' : ',' . $fraction);
    }
}
