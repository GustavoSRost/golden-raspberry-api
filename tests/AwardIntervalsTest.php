<?php

declare(strict_types=1);

namespace Tests;

use App\AwardIntervals;
use PHPUnit\Framework\TestCase;

final class AwardIntervalsTest extends TestCase
{
    public function testReturnsEmptyListsWithoutWins(): void
    {
        self::assertSame(['min' => [], 'max' => []], AwardIntervals::minAndMax([]));
    }

    public function testReturnsEmptyListsWhenNoProducerWonTwice(): void
    {
        self::assertSame(
            ['min' => [], 'max' => []],
            AwardIntervals::minAndMax([$this->win('Ana', 2000), $this->win('Bia', 2001)])
        );
    }

    public function testUsesTheSameIntervalAsMinAndMaxWhenThereIsOnlyOne(): void
    {
        $interval = $this->interval('Ana', 5, 2000, 2005);

        self::assertSame(
            ['min' => [$interval], 'max' => [$interval]],
            AwardIntervals::minAndMax([$this->win('Ana', 2000), $this->win('Ana', 2005)])
        );
    }

    public function testComparesConsecutiveWinsOnly(): void
    {
        $result = AwardIntervals::minAndMax([
            $this->win('Ana', 2000),
            $this->win('Ana', 2002),
            $this->win('Ana', 2010),
        ]);

        self::assertSame([$this->interval('Ana', 2, 2000, 2002)], $result['min']);
        self::assertSame([$this->interval('Ana', 8, 2002, 2010)], $result['max']);
    }

    public function testReturnsEveryTiedProducer(): void
    {
        $result = AwardIntervals::minAndMax([
            $this->win('Ana', 2000),
            $this->win('Bia', 2000),
            $this->win('Ana', 2001),
            $this->win('Bia', 2001),
            $this->win('Caio', 2001),
            $this->win('Caio', 2011),
            $this->win('Ana', 2011),
        ]);

        self::assertSame(
            [$this->interval('Ana', 1, 2000, 2001), $this->interval('Bia', 1, 2000, 2001)],
            $result['min']
        );
        self::assertSame(
            [$this->interval('Caio', 10, 2001, 2011), $this->interval('Ana', 10, 2001, 2011)],
            $result['max']
        );
    }

    public function testCountsTwoWinsInTheSameYearAsZero(): void
    {
        $result = AwardIntervals::minAndMax([$this->win('Ana', 2000), $this->win('Ana', 2000)]);

        self::assertSame([$this->interval('Ana', 0, 2000, 2000)], $result['min']);
    }

    private function win(string $producer, int $year): array
    {
        return ['producer' => $producer, 'year' => $year];
    }

    private function interval(string $producer, int $interval, int $previousWin, int $followingWin): array
    {
        return compact('producer', 'interval', 'previousWin', 'followingWin');
    }
}
