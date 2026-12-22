<?php

namespace App\Services\NewLplpo;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class BekasiFaskesIdentity
{
    public static function normalizeName(?string $name): string
    {
        $name = mb_strtolower(trim($name ?? ''), 'UTF-8');
        $name = preg_replace('/^puskesmas[\s\p{Z}]+/u', '', $name);

        return preg_replace('/[\s\p{Z}]+/u', '', $name ?? '') ?? '';
    }

    public static function hash(string $code, string $name): string
    {
        $code = trim($code);
        $normalized = self::normalizeName($name);

        if ($code === '' || $normalized === '') {
            throw new RuntimeException('Kode sarana atau nama PKM tidak valid.');
        }

        return hash('sha256', json_encode([$code, $normalized], JSON_THROW_ON_ERROR));
    }

    /** Attribute values shared by import and reconstruction. */
    public static function attributes(array $row): array
    {
        foreach (['smiley_kode_sarana', 'nama_pkm', 'smiley_nama_fasyankes'] as $field) {
            if (!isset($row[$field]) || !is_string($row[$field])
                || trim($row[$field]) === '' || mb_strlen($row[$field]) > 255) {
                throw new RuntimeException('Identitas raw tidak valid: ' . $field);
            }
        }

        return [
            'identity_hash' => self::hash($row['smiley_kode_sarana'], $row['nama_pkm']),
            'kode_sarana' => trim($row['smiley_kode_sarana']),
            'nama_pkm_normalized' => self::normalizeName($row['nama_pkm']),
            'nama_pkm' => trim($row['nama_pkm']),
            'nama_fasyankes' => trim($row['smiley_nama_fasyankes']),
        ];
    }

    /** Stop a new import until the one-time reconstruction has finished. */
    public static function assertReady(): void
    {
        if (!Schema::hasColumns('bekasi_lplpo_faskes', ['identity_hash', 'nama_pkm_normalized'])) {
            throw new RuntimeException('Jalankan migration identitas faskes terlebih dahulu.');
        }

        if (DB::table('bekasi_lplpo_faskes')
            ->where(function ($query) {
                $query->whereNull('identity_hash')->orWhereNull('nama_pkm_normalized');
            })->exists()) {
            throw new RuntimeException('Identitas faskes lama belum direkonstruksi. Jalankan bekasi:lplpo-rebuild.');
        }
    }
}
