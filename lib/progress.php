<?php
declare(strict_types=1);

/**
 * Compute BookNoy stage (1–10) from progress fraction.
 */
function progressToStage(float $progressPct, array $stageThresholds): int {
    $progressPct = max(0, min(1, $progressPct));
    foreach ($stageThresholds as $stage => $range) {
        $low = $range[0];
        $high = $range[1];
        if ($progressPct >= $low && $progressPct <= $high) {
            return (int) $stage;
        }
    }
    return 10;
}
