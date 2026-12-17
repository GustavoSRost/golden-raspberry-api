<?php

declare(strict_types=1);

namespace App;

final class AwardIntervals
{
    /** @param list<array{producer: string, year: int}> $wins em ordem crescente de ano */
    public static function minAndMax(array $wins): array
    {
        $last = [];
        $min = $max = [];
        $minValue = PHP_INT_MAX;
        $maxValue = PHP_INT_MIN;

        foreach ($wins as ['producer' => $producer, 'year' => $year]) {
            if (isset($last[$producer])) {
                $interval = $year - $last[$producer];
                $item = [
                    'producer' => $producer,
                    'interval' => $interval,
                    'previousWin' => $last[$producer],
                    'followingWin' => $year,
                ];

                if ($interval < $minValue) {
                    $minValue = $interval;
                    $min = [$item];
                } elseif ($interval === $minValue) {
                    $min[] = $item;
                }

                if ($interval > $maxValue) {
                    $maxValue = $interval;
                    $max = [$item];
                } elseif ($interval === $maxValue) {
                    $max[] = $item;
                }
            }
            $last[$producer] = $year;
        }

        return ['min' => $min, 'max' => $max];
    }
}
