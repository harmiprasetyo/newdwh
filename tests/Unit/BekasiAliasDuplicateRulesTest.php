<?php

namespace Tests\Unit;

use App\Services\NewLplpo\BekasiAliasDuplicateRules as Rules;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class BekasiAliasDuplicateRulesTest extends TestCase
{
    private function row(string $code, string $sourceName): array
    {
        $row = [
            'smiley_kode_sarana' => $code,
            'smiley_nama_fasyankes' => $sourceName,
            'nama_pkm' => 'Puskesmas Contoh',
            'nomor_lplpo' => 'LPLPO-TEST',
            'tanggal' => '2026-12-01',
            'nama_obat' => 'Obat uji',
            'satuan' => 'Tablet',
            'kode_obat_kfa' => null,
            'expired_date' => '2028-01-01',
        ];
        foreach (Rules::QUANTITY_FIELDS as $field) {
            $row[$field] = '0.00';
        }
        $row['stok_awal_program'] = '5388.00';
        $row['penerimaan_program'] = '2000.0000';
        $row['penggunaan_program'] = '1958.00';
        $row['permintaan'] = '0';
        return $row;
    }

    public function test_ignores_only_alias_fields_and_exact_decimal_formatting(): void
    {
        $a = $this->row('AP-TEST', 'Apotek Contoh');
        $b = $this->row('TEST', 'Puskesmas Contoh');
        $b['stok_awal_program'] = '5388';
        self::assertSame([], Rules::changedFields([$a, $b]));
        self::assertSame('CROSS_CODE_ONLY', Rules::classify(2, [], []));
    }

    public function test_null_zero_and_metadata_differences_remain_visible(): void
    {
        $a = $this->row('AP-TEST', 'Apotek Contoh');
        $b = $this->row('TEST', 'Puskesmas Contoh');
        $b['permintaan'] = null;
        $b['nama_obat'] = 'Nama lain';
        $b['extra'] = null;
        self::assertSame(['extra', 'nama_obat', 'permintaan'], Rules::changedFields([$a, $b]));
        self::assertSame('NEEDS_REVIEW', Rules::classify(2, [], ['NON_ALIAS_PAYLOAD_FIELDS_DIFFER']));
    }

    public function test_other_flags_and_evidence_errors_never_classify_as_clean_alias(): void
    {
        self::assertSame('NEEDS_REVIEW', Rules::classify(2, [], ['DIFFERENT_BATCH']));
        self::assertSame('NEEDS_REVIEW', Rules::classify(2, [], ['CURRENT_MAPPING_OR_IDENTITY_CHANGED']));
        self::assertSame('SAME_CODE_MULTI_IDENTITY', Rules::classify(1, [], []));
        self::assertSame('EVIDENCE_MISMATCH', Rules::classify(2, ['RAW_QUANTITY_MISMATCH'], []));
    }

    public function test_exact_decimal_arithmetic_preserves_null_zero_sign_and_large_value(): void
    {
        self::assertSame('10776.0000', Rules::multiply('5388.00', 2));
        self::assertSame('0.0000', Rules::multiply('-0.0000', 3));
        self::assertSame('-0.0003', Rules::multiply('-0.0001', 3));
        self::assertSame('0.0000', Rules::multiply('-17.0000', 0));
        self::assertNull(Rules::multiply(null, 5));
        self::assertSame('249999999999999999997.5000', Rules::multiply('9999999999999999.9999', 25000));
    }

    public function test_simulation_distinguishes_snapshot_occurrences_and_raw_members(): void
    {
        $row = $this->row('TEST', 'Contoh');
        $row['stok_awal_jkn'] = null;
        $result = Rules::simulation($row, 2, 3);
        self::assertSame([
            'candidate' => '5388.0000',
            'raw_sum' => '10776.0000',
            'raw_difference' => '5388.0000',
            'observation_sum' => '16164.0000',
            'observation_difference' => '10776.0000',
        ], $result['stok_awal_program']);
        self::assertNull($result['stok_awal_jkn']['raw_difference']);
        self::assertSame('0.0000', $result['permintaan']['raw_difference']);
    }

    public function test_invalid_multiplicity_and_missing_quantity_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        Rules::simulation($this->row('TEST', 'Contoh'), 3, 2);
    }

    public function test_missing_quantity_is_not_equivalent_to_null(): void
    {
        $row = $this->row('TEST', 'Contoh');
        unset($row['permintaan']);
        $this->expectException(RuntimeException::class);
        Rules::quantities($row);
    }
}
