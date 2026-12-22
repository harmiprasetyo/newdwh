<?php

namespace App\Services\NewLplpo;

final class BekasiSnapshotComparison
{
    /**
     * Compare multisets of raw IDs, preserving repeated occurrences.
     * Snapshot membership comparison is not a logical item-version decision.
     */
    public static function membership(array $before, array $after): array
    {
        $added = $removed = $changed = $newIds = $missingIds = 0;

        foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $id) {
            $old = (int) ($before[$id] ?? 0);
            $new = (int) ($after[$id] ?? 0);
            $added += max(0, $new - $old);
            $removed += max(0, $old - $new);
            $changed += (int) ($old !== $new);
            $newIds += (int) ($old === 0 && $new > 0);
            $missingIds += (int) ($old > 0 && $new === 0);
        }

        return [
            'before_occurrences' => array_sum($before),
            'after_occurrences' => array_sum($after),
            'new_raw_members' => $newIds,
            'missing_raw_members' => $missingIds,
            'changed_raw_multiplicity' => $changed,
            'added_occurrences' => $added,
            'removed_occurrences' => $removed,
            'same_membership' => $changed === 0 ? 'YES' : 'NO',
        ];
    }
}
