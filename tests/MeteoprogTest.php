<?php

namespace Iwea\Tests;

use Iwea\Weather\Meteoprog;
use PHPUnit\Framework\TestCase;

class MeteoprogTest extends TestCase
{
    private const FIXTURE = __DIR__ . '/fixtures/meteoprog-kyiv-2026-12-30.html';

    public function testParsesSevenDaysAcrossYearBoundary(): void
    {
        $html = file_get_contents(self::FIXTURE);

        $this->assertSame([
            ['date' => '2026-12-30', 'min' => 3, 'max' => 4],
            ['date' => '2026-12-31', 'min' => 3, 'max' => 4],
            ['date' => '2027-01-01', 'min' => 4, 'max' => 7],
            ['date' => '2027-01-02', 'min' => 6, 'max' => 7],
            ['date' => '2027-01-03', 'min' => 4, 'max' => 8],
            ['date' => '2027-01-04', 'min' => 9, 'max' => 9],
            ['date' => '2027-01-05', 'min' => 3, 'max' => 9],
        ], Meteoprog::parseForecast($html, new \DateTimeImmutable('2026-12-30 12:06')));
    }

    public function testNightWarmerThanDayStillGivesMinBelowMax(): void
    {
        // The site shows day and night temperatures, so "night" can be the higher one.
        $html = str_replace(['+4°C</span>', '+3°C</span>'], ['-5°C</span>', '0°C</span>'], file_get_contents(self::FIXTURE));

        $first = Meteoprog::parseForecast($html, new \DateTimeImmutable('2026-12-30'))[0];

        $this->assertSame(['date' => '2026-12-30', 'min' => -5, 'max' => 0], $first);
    }

    public function testChangedMarkupThrowsInsteadOfReturningNothing(): void
    {
        $this->expectException(\RuntimeException::class);
        Meteoprog::parseForecast('<html><body>redesigned</body></html>', new \DateTimeImmutable('2026-12-30'));
    }
}
