<?php

namespace Tests\Unit;

use App\Services\NewLplpo\BekasiQuantityMath as Math;
use PHPUnit\Framework\TestCase;

final class BekasiQuantityMathTest extends TestCase
{
    public function test_exact_decimal_addition_with_carry_and_negative(): void
    {
        self::assertSame('10000000000000000.0000', Math::add('9999999999999999.9999','0.0001'));
        self::assertSame('0.0000', Math::add('-2.5500', '2.5500'));
        self::assertSame('-0.0001', Math::add('1.2345','-1.2346'));
        self::assertSame('999.9999', Math::add('1000.0000','-0.0001'));
        self::assertSame('-3.1300', Math::add('-1.01','-2.12'));
    }

    public function test_strict_and_known_sum_preserve_null_and_zero(): void
    {
        self::assertNull(Math::strictSum(['1.0000', null]));
        self::assertNull(Math::knownSum([null,null]));
        self::assertSame('0.0000', Math::knownSum([null,'0.0000']));
        self::assertSame('3.5000', Math::knownSum(['1.2',null,'2.3']));
        self::assertGreaterThan(0, Math::compare('10000000000000000.0000','9999999999999999.9999'));
        self::assertLessThan(0, Math::compare('-100','-9'));
        self::assertSame('12.345,6', Math::format('12345.6000'));
        self::assertSame('—', Math::format(null));
    }
}
