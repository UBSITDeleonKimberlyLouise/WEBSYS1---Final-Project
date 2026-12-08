<?php

const GRADE_TERMS = ['Term 1', 'Term 2', 'Term 3'];

function normalizePeriod(?string $period): ?string
{
    return ['Prelim' => 'Term 1', 'Midterm' => 'Term 2', 'Finals' => 'Term 3'][$period] ?? $period;
}

function finalGrade(array $terms): ?int
{
    $values = [];
    foreach (['Term 1', 'Term 2', 'Term 3'] as $t) {
        if (!isset($terms[$t]) || $terms[$t] === null || $terms[$t] === '') {
            return null;
        }
        $values[] = (float)$terms[$t];
    }
    return (int)round(array_sum($values) / 3, 0, PHP_ROUND_HALF_UP);
}

function promotionGuide(array $finals): string
{
    if (!$finals || in_array(null, $finals, true)) {
        return 'Incomplete';
    }
    $failed = count(array_filter($finals, static function ($f) { return $f < 75; }));
    if ($failed === 0) {
        return 'Promoted';
    }
    return $failed <= 2 ? 'For remedial (' . $failed . ' failed)' : 'Retained (' . $failed . ' failed)';
}

function generalAverage(array $finals): ?float
{
    if (!$finals || in_array(null, $finals, true)) {
        return null;
    }
    return round(array_sum($finals) / count($finals), 2);
}
