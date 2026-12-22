<?php

namespace Tests\Unit;

use App\Services\NewLplpo\BekasiSnapshotComparison;
use PHPUnit\Framework\TestCase;

class BekasiSnapshotComparisonTest extends TestCase
{
    public function test_same_raw_ids_with_changed_multiplicity_are_not_equal(): void
    {
        $summary = BekasiSnapshotComparison::membership([1752 => 1, 7687 => 2], [1752 => 1, 7687 => 1]);
        $this->assertSame('NO', $summary['same_membership']);
        $this->assertSame(1, $summary['removed_occurrences']);
        $this->assertSame(0, $summary['missing_raw_members']);
    }

    public function test_replacement_does_not_hide_unchanged_record(): void
    {
        $summary = BekasiSnapshotComparison::membership([1752 => 1, 1753 => 1], [1752 => 1, 7687 => 1]);
        $this->assertSame(1, $summary['new_raw_members']);
        $this->assertSame(1, $summary['missing_raw_members']);
        $this->assertSame(1, $summary['added_occurrences']);
        $this->assertSame(1, $summary['removed_occurrences']);
    }

    public function test_same_membership_is_order_independent(): void
    {
        $summary = BekasiSnapshotComparison::membership([1752 => 1, 7687 => 2], [7687 => 2, 1752 => 1]);
        $this->assertSame('YES', $summary['same_membership']);
        $this->assertSame(0, $summary['changed_raw_multiplicity']);
    }
}
