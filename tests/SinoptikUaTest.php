<?php

namespace Iwea\Tests;

use Iwea\Weather\SinoptikUa;

/**
 * Sinoptik sometimes answers 200 with a page that has no forecast in it.
 */
class SinoptikUaTest extends AdapterTestCase
{
    private const SHELL = 'sinoptik-empty-shell-2026-12-30.html';
    private const FULL  = 'sinoptik-kyiv-2026-12-30.html';

    public function testEmptyPageIsAskedForAgain(): void
    {
        $days = $this->collect(self::SHELL, self::SHELL, self::FULL);

        $this->assertSame(7, $days);
        $this->assertSame([6, 5, 6, 6, 8, 9, 4], array_column($this->rows, 'max_temp'));
    }

    public function testThreeEmptyPagesAreAFailure(): void
    {
        try {
            $this->collect(self::SHELL, self::SHELL, self::SHELL, self::FULL);
            $this->fail('An empty page was taken for a forecast');
        } catch (\RuntimeException $e) {
            $this->assertSame('empty page 3 times in a row', $e->getMessage());
        }
        $this->assertSame([], $this->rows);
    }

    private function collect(string ...$fixtures): int
    {
        $source = new SinoptikUa($this->client(...array_map($this->fixture(...), $fixtures)), $this->model(), retryPause: 0);
        $source->buildQuery(['name_sinoptik' => 'київ']);

        return $source->addWeatherData();
    }
}
