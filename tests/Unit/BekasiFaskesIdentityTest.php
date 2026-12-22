<?php

namespace Tests\Unit;

use App\Services\NewLplpo\BekasiFaskesIdentity;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class BekasiFaskesIdentityTest extends TestCase
{
    public function test_same_code_different_puskesmas_are_distinct(): void
    {
        $this->assertNotSame(
            BekasiFaskesIdentity::hash('3275020001', 'Puskesmas Aren Jaya'),
            BekasiFaskesIdentity::hash('3275020001', 'Puskesmas Pengasinan')
        );
    }

    public function test_spacing_case_and_prefix_normalize(): void
    {
        $this->assertSame(
            BekasiFaskesIdentity::hash('3275020004', 'Puskesmas Jati Kramat'),
            BekasiFaskesIdentity::hash(' 3275020004 ', 'JATIKRAMAT')
        );
    }

    public function test_two_sarana_codes_for_same_puskesmas_stay_separate(): void
    {
        $this->assertNotSame(
            BekasiFaskesIdentity::hash('3275020004', 'Puskesmas Jati Kramat'),
            BekasiFaskesIdentity::hash('AP3275-008', 'Puskesmas Jati Kramat')
        );
    }

    public function test_empty_identity_is_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        BekasiFaskesIdentity::hash('3275020004', '');
    }
}
