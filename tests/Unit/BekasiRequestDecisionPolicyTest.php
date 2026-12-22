<?php

namespace Tests\Unit;

use App\Services\NewLplpo\BekasiRequestDecisionPolicy as Policy;
use PHPUnit\Framework\TestCase;

final class BekasiRequestDecisionPolicyTest extends TestCase
{
    private function runData(): object
    {
        return (object) [
            'status' => 'CANDIDATE',
            'reporting_status' => 'NOT_APPROVED',
            'summary' => '{"canonical_membership":"YES"}',
        ];
    }

    private function group(): array
    {
        return [
            'pattern' => 'ZERO_VS_POSITIVE_PAIR',
            'mapping_status' => 'MAPPED',
            'flags' => ['MULTIVARIANT', 'SHARED_STOCK_VECTOR'],
            'requests' => [['id' => 714, 'value' => '1000.0000'], ['id' => 715, 'value' => '0.0000']],
        ];
    }

    public function test_only_clean_pairs_are_eligible(): void
    {
        self::assertSame([], Policy::precheck($this->group(), $this->runData()));
        foreach (['DIFFERENT_BATCH', 'UNMAPPED', 'INVALID_MASTER', 'ALIAS_DUPLICATE', 'REPEATED_PAYLOAD', 'UNKNOWN_FLAG'] as $flag) {
            $group = $this->group();
            $group['flags'][] = $flag;
            self::assertContains($flag, Policy::precheck($group, $this->runData()));
        }
        $group = $this->group();
        $group['mapping_status'] = 'UNMAPPED';
        self::assertContains('UNMAPPED', Policy::precheck($group, $this->runData()));
        $group = $this->group();
        $group['pattern'] = 'OTHER_REQUEST_PATTERN';
        self::assertContains('PATTERN_NOT_ELIGIBLE', Policy::precheck($group, $this->runData()));
        $run = $this->runData();
        $run->summary = '{"canonical_membership":"NO"}';
        self::assertContains('SNAPSHOT_NOT_STABLE', Policy::precheck($this->group(), $run));
        $run = $this->runData();
        $run->reporting_status = 'APPROVED';
        self::assertContains('RUN_NOT_EDITABLE', Policy::precheck($this->group(), $run));
    }

    public function test_zero_and_positive_require_explicit_item_selection(): void
    {
        $requests = $this->group()['requests'];
        self::assertSame('0.0000', Policy::chosen($requests, 715)['value']);
        self::assertSame('1000.0000', Policy::chosen($requests, 714)['value']);
        self::assertNull(Policy::chosen($requests, 999));
    }

    public function test_decision_transitions_never_overwrite_active_selection(): void
    {
        self::assertTrue(Policy::canTransition(null, 'SELECT_ONE'));
        self::assertFalse(Policy::canTransition(null, 'REVOKE'));
        self::assertFalse(Policy::canTransition('SELECT_ONE', 'SELECT_ONE'));
        self::assertTrue(Policy::canTransition('SELECT_ONE', 'REVOKE'));
        self::assertFalse(Policy::canTransition('REVOKE', 'REVOKE'));
        self::assertTrue(Policy::canTransition('REVOKE', 'SELECT_ONE'));
        self::assertFalse(Policy::canTransition(null, 'APPROVE'));
    }

    public function test_fingerprint_is_deterministic_but_sensitive_to_value_and_lineage(): void
    {
        $a = ['run_id' => 1, 'items' => [['id' => 715, 'value' => '0.0000']], 'members' => [1, 2]];
        $b = ['members' => [1, 2], 'items' => [['value' => '0.0000', 'id' => 715]], 'run_id' => 1];
        self::assertSame(Policy::fingerprint($a), Policy::fingerprint($b));
        $b['items'][0]['value'] = '1000.0000';
        self::assertNotSame(Policy::fingerprint($a), Policy::fingerprint($b));
        $b = $a;
        $b['members'] = [2, 1];
        self::assertNotSame(Policy::fingerprint($a), Policy::fingerprint($b));
    }
}
