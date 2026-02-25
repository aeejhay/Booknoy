<?php
declare(strict_types=1);

/**
 * Generate a random multiset of tile USD values that sum exactly to goal.
 * Uses allowed values [50, 20, 15, 10, 5]. Tile count varies so the sum equals goal.
 */
function generateTiles(int $goal, array $allowedValues = [50, 20, 15, 10, 5]): array {
    rsort($allowedValues, SORT_NUMERIC);
    $tiles = [];
    $remaining = $goal;
    while ($remaining > 0) {
        $candidates = array_filter($allowedValues, fn($v) => $v <= $remaining);
        if (empty($candidates)) {
            break;
        }
        if ($remaining >= 20 && count($candidates) > 1 && mt_rand(1, 100) <= 60) {
            $candidates = array_filter($candidates, fn($v) => $v <= 20);
            if (empty($candidates)) {
                $candidates = array_filter($allowedValues, fn($v) => $v <= $remaining);
            }
        }
        $candidates = array_values($candidates);
        $pick = $candidates[array_rand($candidates)];
        $tiles[] = $pick;
        $remaining -= $pick;
    }
    if ($remaining !== 0) {
        return generateTiles($goal, $allowedValues);
    }
    shuffle($tiles);
    return $tiles;
}
