<?php

namespace App\Services\NewLplpo;

final class BekasiRequestDecisionPolicy
{
    public const VERSION = '1.0.2.3B.2';
    public const ALLOWED_FLAGS = ['MULTIVARIANT', 'SHARED_STOCK_VECTOR'];

    /** Only the specific, positively identified request-only pair can enter manual selection. */
    public static function precheck(array $group, object $run): array
    {
        $blockers = [];
        if ($run->status !== 'CANDIDATE' || $run->reporting_status !== 'NOT_APPROVED') {
            $blockers[] = 'RUN_NOT_EDITABLE';
        }
        $summary = json_decode($run->summary, true, 512, JSON_THROW_ON_ERROR);
        if (($summary['canonical_membership'] ?? null) !== 'YES') {
            $blockers[] = 'SNAPSHOT_NOT_STABLE';
        }
        if ($group['pattern'] !== 'ZERO_VS_POSITIVE_PAIR') {
            $blockers[] = 'PATTERN_NOT_ELIGIBLE';
        }
        if ($group['mapping_status'] !== 'MAPPED') {
            $blockers[] = $group['mapping_status'];
        }
        if (!in_array('MULTIVARIANT', $group['flags'], true)) {
            $blockers[] = 'MISSING_MULTIVARIANT_FLAG';
        }
        foreach (array_diff($group['flags'], self::ALLOWED_FLAGS) as $flag) {
            $blockers[] = $flag;
        }
        return array_values(array_unique($blockers));
    }

    /** Stable across MySQL JSON key reordering; list ordering remains significant. */
    public static function fingerprint(array $snapshot): string
    {
        return BekasiEffectiveRules::hash(self::sortKeys($snapshot));
    }

    private static function sortKeys(array $value): array
    {
        if (!array_is_list($value)) {
            ksort($value, SORT_STRING);
        }
        foreach ($value as &$entry) {
            if (is_array($entry)) {
                $entry = self::sortKeys($entry);
            }
        }
        unset($entry);
        return $value;
    }

    /** The reviewer supplies the selected ID; zero is an equally valid explicit choice. */
    public static function chosen(array $requests, int $itemId): ?array
    {
        foreach ($requests as $request) {
            if ($request['id'] === $itemId) {
                return $request;
            }
        }
        return null;
    }

    public static function canTransition(?string $previous, string $action): bool
    {
        return match ($action) {
            'SELECT_ONE' => $previous === null || $previous === 'REVOKE',
            'REVOKE' => $previous === 'SELECT_ONE',
            default => false,
        };
    }
}
