<?php

namespace Iwea\Tests;

use Iwea\Cache\FileCache;
use Iwea\Core\Model;
use Iwea\Database\Database;
use PHPUnit\Framework\TestCase;

class ModelForecastTest extends TestCase
{
    private const SITES = [
        ['id' => 4, 'name' => 'OpenMeteo', 'color' => ''],
        ['id' => 6, 'name' => 'Meteoprog', 'color' => ''],
    ];

    private string $cacheDir;

    /** @var list<array> rows the weather table gives */
    private array $weather = [];

    protected function setUp(): void
    {
        $this->cacheDir   = sys_get_temp_dir() . '/iwea-cache-' . bin2hex(random_bytes(6)) . '/';
        $_COOKIE['site_id'] = 6;
        $_COOKIE['city_id'] = 1;
    }

    protected function tearDown(): void
    {
        unset($_COOKIE['site_id'], $_COOKIE['city_id']);
        array_map('unlink', glob($this->cacheDir . '*'));
        @rmdir($this->cacheDir);
    }

    public function testCompareKeepsEverySourceOnItsOwnDates(): void
    {
        $this->weather = [
            $this->row(4, '2026-12-30', 2, 5),
            $this->row(4, '2027-01-01', 4, 8),
            $this->row(6, '2027-01-01', 6, 10),
            $this->row(6, '2027-01-02', 5, 9),
        ];

        $weather = $this->model()->getWeatherAll('2026-12-30');

        // Nobody has 31.12: the day stays on the axis as a gap.
        $this->assertSame(['30.12.2026', '31.12.2026', '01.01.2027', '02.01.2027'], $weather['categories']);
        $this->assertEquals([5, null, 8, null], $weather['series_max'][0]['data']);
        $this->assertEquals([null, null, 10, 9], $weather['series_max'][1]['data']);
        $this->assertEquals([null, null, 6, 5], $weather['series'][1]['data']);
        $this->assertEquals([5, null, 9, 9], $weather['series_max'][2]['data'], 'average');
        $this->assertSame([5.0, null, 9.0, 9.0], array_column($weather['forecasts'], 'max'));
    }

    public function testHomeDoesNotShowTomorrowAsToday(): void
    {
        $day = fn(int $shift): string => (new \DateTime("{$shift} day", new \DateTimeZone('Europe/Kyiv')))->format('Y-m-d');
        $this->weather = [$this->row(6, $day(1), 3, 7), $this->row(6, $day(2), 4, 8)];

        $weather = $this->model()->getWeather();

        $this->assertSame([null, 7.0, 8.0], array_column($weather['forecasts'], 'max'));
        $this->assertEquals([null, 3, 4], $weather['series'][0]['data']);
    }

    public function testEmptyForecastIsNotCachedAndCronCanDropTheRest(): void
    {
        $model = $this->model();
        $this->assertSame([], $model->getWeatherAll('2026-12-30')['categories']);

        $this->weather = [$this->row(4, '2026-12-30', 2, 5)];
        $this->assertSame(['30.12.2026'], $model->getWeatherAll('2026-12-30')['categories']);

        $this->weather[] = $this->row(4, '2026-12-31', 3, 6);
        $this->assertSame(['30.12.2026'], $model->getWeatherAll('2026-12-30')['categories'], 'still cached');

        $model->clearCache();
        $this->assertSame(['30.12.2026', '31.12.2026'], $model->getWeatherAll('2026-12-30')['categories']);
    }

    private function row(int $siteId, string $date, int $min, int $max): array
    {
        return ['site_id' => $siteId, 'date' => $date, 'min' => $min, 'max' => $max];
    }

    private function model(): Model
    {
        $db = $this->createStub(Database::class);
        $db->method('query')->willReturnCallback(fn(string $sql): array => match (true) {
            str_contains($sql, 'UNIX_TIMESTAMP') => [['updated_at' => time()]],
            str_contains($sql, 'FROM weather')   => $this->weather,
            str_contains($sql, 'FROM site')      => self::SITES,
            default                              => [['name' => 'Київ']],
        });

        return new Model($db, new FileCache(10800, $this->cacheDir));
    }
}
