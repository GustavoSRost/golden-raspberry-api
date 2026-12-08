<?php

declare(strict_types=1);

namespace App;

final class AwardIntervals
{
    public static function minAndMax(array $wins): array
    {
        usort($wins, static fn (array $a, array $b): int
            => strcmp($a['producer'], $b['producer']) ?: $a['year'] <=> $b['year']);

        $intervals = [];
        foreach ($wins as $index => $win) {
            $previous = $wins[$index - 1] ?? null;
            if ($previous !== null && $previous['producer'] === $win['producer']) {
                $intervals[] = [
                    'producer' => $win['producer'],
                    'interval' => $win['year'] - $previous['year'],
                    'previousWin' => $previous['year'],
                    'followingWin' => $win['year'],
                ];
            }
        }

        if ($intervals === []) {
            return ['min' => [], 'max' => []];
        }

        $values = array_column($intervals, 'interval');
        $matching = static fn (int $target): array => array_values(array_filter(
            $intervals,
            static fn (array $item): bool => $item['interval'] === $target
        ));

        return ['min' => $matching(min($values)), 'max' => $matching(max($values))];
    }
}
