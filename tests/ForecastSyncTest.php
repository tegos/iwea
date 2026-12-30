<?php

namespace Iwea\Tests;

use Iwea\Logger\Logger;
use Iwea\Weather\{ForecastSync, ISiteHelper};
use PHPUnit\Framework\TestCase;

class ForecastSyncTest extends TestCase
{
    private const CITIES = [['id' => 1, 'name' => 'Київ'], ['id' => 3, 'name' => 'Одеса']];

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/iwea-sync-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
        ini_set('error_log', $this->dir . '/stderr');
    }

    protected function tearDown(): void
    {
        ini_restore('error_log');
        array_map('unlink', glob($this->dir . '/*'));
        rmdir($this->dir);
    }

    public function testEveryFailedCityIsLoggedAsErrorAndOtherSourcesStillRun(): void
    {
        $synced = $this->sync([
            'Interia'   => $this->source(fn(int $city): int => $city === 3 ? throw new \RuntimeException('wrong city') : 7),
            'OpenMeteo' => $this->source(fn(): int => 0),
            'Meteoprog' => $this->source(fn(): int => 7),
        ]);

        $this->assertSame(['Interia', 'Meteoprog'], $synced);
        $this->assertSame([
            '[ERROR] [CRON] Interia, Одеса: wrong city',
            '[ERROR] [CRON] OpenMeteo, Київ: no forecast days stored',
            '[ERROR] [CRON] OpenMeteo, Одеса: no forecast days stored',
        ], $this->loggedErrors());
    }

    public function testNothingIsSyncedWhenEverySourceFails(): void
    {
        $down = fn(): int => throw new \RuntimeException('Could not resolve host');

        $this->assertSame([], $this->sync(['Interia' => $this->source($down), 'OpenMeteo' => $this->source($down)]));
        $this->assertCount(4, $this->loggedErrors());
    }

    public function testApiKeysDoNotReachTheLog(): void
    {
        $this->sync(['OpenWeatherMap' => $this->source(
            fn(): int => throw new \RuntimeException('401 for https://host/forecast?lat=1&appid=s3cret&units=metric')
        )]);

        $this->assertStringContainsString('appid=***&units=metric', $this->loggedErrors()[0]);
        $this->assertStringNotContainsString('s3cret', implode(file($this->dir . '/stderr')));
    }

    /** @param array<string, ISiteHelper> $adapters */
    private function sync(array $adapters): array
    {
        $sites = [];
        foreach (array_keys($adapters) as $i => $name) {
            $sites[] = ['id' => $i + 1, 'name' => $name];
        }

        return (new ForecastSync(new Logger($this->dir)))
            ->run($sites, self::CITIES, fn(string $name): ISiteHelper => $adapters[$name]);
    }

    /** @param \Closure(int): int $fetch stores the forecast of the city and returns the number of days */
    private function source(\Closure $fetch): ISiteHelper
    {
        return new class ($fetch) implements ISiteHelper {
            private int $cityId = 0;

            public function __construct(private \Closure $fetch)
            {
            }

            public function buildQuery(array $city): void
            {
            }

            public function setSiteId(int $id): void
            {
            }

            public function setCityId(int $id): void
            {
                $this->cityId = $id;
            }

            public function addWeatherData(): int
            {
                return ($this->fetch)($this->cityId);
            }
        };
    }

    private function loggedErrors(): array
    {
        $lines = file(glob($this->dir . '/*.log')[0], FILE_IGNORE_NEW_LINES);

        return array_values(array_map(
            fn(string $line): string => substr($line, 20),
            array_filter($lines, fn(string $line): bool => str_contains($line, '[ERROR]'))
        ));
    }
}
