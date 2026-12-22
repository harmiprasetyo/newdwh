<?php

// Pure PHP smoke tests, no Laravel bootstrap, database, or Tests\TestCase.
// Execute in NewDWH: php tools/bekasi-test-auto-dataset.php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

require_once __DIR__ . '/../app/Services/NewLplpo/BekasiReportingPreviewRules.php';
require_once __DIR__ . '/../app/Services/NewLplpo/BekasiAutomaticDatasetSelector.php';

use App\Services\NewLplpo\BekasiAutomaticDatasetSelector as Selector;

function runFixture(
    int $id, int $snapshot, string $from, string $to, string $capturedAt,
    string $canonical = 'YES'
): object {
    return (object) [
        'id' => $id, 'snapshot_run_id' => $snapshot, 'compare_run_id' => $snapshot - 1,
        'scope' => "$from:$to", 'start_date' => $from, 'end_date' => $to,
        'captured_at' => $capturedAt, 'summary' => json_encode(['canonical_membership' => $canonical]),
    ];
}

$passed = 0;
function checkSame(string $label, mixed $expected, mixed $actual): void
{
    global $passed;
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL: $label\nExpected: " . var_export($expected, true)
            . "\nActual: " . var_export($actual, true) . "\n");
        exit(1);
    }
    $passed++;
    echo "PASS: $label\n";
}

// Older full December; newer rolling capture with less December coverage.
$old = runFixture(1, 2, '2026-11-13', '2026-12-31', '2027-01-02 08:00:00');
$new = runFixture(2, 4, '2026-12-15', '2027-01-18', '2027-01-18 08:00:00');
$unstable = runFixture(3, 6, '2027-01-01', '2027-01-31', '2027-02-01 08:00:00', 'NO');
$malformed = runFixture(4, 8, '2027-01-01', '2027-01-31', '2027-02-02 08:00:00');
$malformed->summary = 'invalid-json';
$invalid = runFixture(5, 10, '2027-02-30', '2027-03-01', '2027-03-02 08:00:00');
$mismatch = runFixture(6, 12, '2027-02-01', '2027-02-28', '2027-03-02 08:00:00');
$mismatch->scope = '2027-01-01:2027-02-28';
$self = runFixture(7, 14, '2027-02-01', '2027-02-28', '2027-03-02 08:00:00');
$self->compare_run_id = $self->snapshot_run_id;
$wide = runFixture(8, 16, '2023-01-01', '2027-02-28', '2027-03-02 08:00:00');

$catalog = Selector::selectMonths([$new, $old, $unstable, $malformed, $invalid, $mismatch, $self, $wide]);
checkSame('A union of eligible months, sorted; invalid/unstable excluded',
    ['2026-11','2026-12','2027-01'], array_keys($catalog));
checkSame('Full older month wins over newer partial month', 1, $catalog['2026-12']['run']->id);
checkSame('January independently resolves to its newer eligible run', 2, $catalog['2027-01']['run']->id);
checkSame('Exact partial start is retained', '2026-11-13', $catalog['2026-11']['period']['from']);
checkSame('Exact partial end is retained', '2027-01-18', $catalog['2027-01']['period']['to']);
checkSame('Full coverage not mislabeled partial', false, $catalog['2026-12']['period']['partial']);
checkSame('Partial coverage flagged', true, $catalog['2027-01']['period']['partial']);
checkSame('Default month is latest eligible month', '2027-01', array_key_last($catalog));

$full = runFixture(9, 18, '2026-12-01', '2027-01-31', '2027-02-02 08:00:00');
$oldRebuilt = clone $old;
$oldRebuilt->id = 99;
$rebuild = clone $full;
$rebuild->id = 10;
$catalog2 = Selector::selectMonths([$full, $oldRebuilt, $new, $rebuild]);
checkSame('New capture wins over freshly rebuilt old capture', 10, $catalog2['2026-12']['run']->id);
checkSame('Newest build ID breaks tie on same target snapshot', 10, $catalog2['2027-01']['run']->id);
checkSame('Older history remains available', 99, $catalog2['2026-11']['run']->id);

// A deliberately missing February between captured January and March.
$march = runFixture(11, 20, '2027-03-01', '2027-03-15', '2027-03-16 08:00:00');
$catalog3 = Selector::selectMonths([$full, $march]);
$timeline = Selector::timeline($catalog3, '2027-01', '2027-03');
checkSame('Missing calendar month stays on axis', ['2027-01','2027-02','2027-03'], array_keys($timeline));
checkSame('Missing month has no run', null, $timeline['2027-02']['run_id']);
checkSame('Missing month has no coverage dates', [null, null],
    [$timeline['2027-02']['from'], $timeline['2027-02']['to']]);
checkSame('Each month carries source run for CSV lineage', [9,null,11], array_column($timeline, 'run_id'));

$timeline2 = Selector::timeline($catalog, '2026-11', '2027-01');
checkSame('Group contiguous assigned months by one scan per run', [
    1 => ['from'=>'2026-11-13','to'=>'2026-12-31','months'=>['2026-11','2026-12']],
    2 => ['from'=>'2027-01-01','to'=>'2027-01-18','months'=>['2027-01']],
], Selector::scanGroups($timeline2));
checkSame('No metadata group or scan for missing February', [9, 11], array_keys(Selector::scanGroups($timeline)));

$rows = [
    ['tanggal'=>'2026-11-30','obat_id'=>7,'item_id'=>1],
    ['tanggal'=>'2026-12-02','obat_id'=>7,'item_id'=>2],
    ['tanggal'=>'2026-12-02','obat_id'=>7,'item_id'=>3],
    ['tanggal'=>'2026-12-02','obat_id'=>8,'item_id'=>4],
    ['tanggal'=>'2027-01-01','obat_id'=>7,'item_id'=>5],
];
checkSame('Overlapping scan: only assigned months and drug, preserve duplicate candidates',
    [1,5], array_column(Selector::assignedCandidates($rows, ['2026-11','2027-01'], [7]), 'item_id'));
checkSame('Duplicates remain for existing quality masking, never deduplicated by selection',
    [2,3], array_column(Selector::assignedCandidates($rows, ['2026-12'], [7]), 'item_id'));
checkSame('Empty eligible catalog and default range', [[], null], [Selector::selectMonths([]), Selector::defaultFrom([])]);

$longCatalog = [
    '2024-01' => [], '2025-02' => [], '2027-01' => [],
];
checkSame('Default start stays within last 24 calendar months', '2025-02', Selector::defaultFrom($longCatalog));
checkSame('24 calendar months allowed', 24, count(Selector::timeline([], '2025-02', '2027-01')));
foreach ([['2025-01','2027-01'], ['2027-02','2027-01'], ['2027-13','2028-01']] as [$from,$to]) {
    try {
        Selector::timeline([], $from, $to);
        checkSame('Invalid/excessive range must throw', true, false);
    } catch (InvalidArgumentException $e) {
        checkSame('Invalid or excessive range rejected', true, true);
    }
}

echo "\n$passed CHECKS PASSED (no database or Laravel bootstrap).\n";
