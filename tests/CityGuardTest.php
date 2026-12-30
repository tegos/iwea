<?php

namespace Iwea\Tests;

use Iwea\Weather\{Interia, ISiteHelper, Meteoprog, SinoptikUa};

/**
 * A page of another city must never be stored as the forecast of the city asked for.
 */
class CityGuardTest extends AdapterTestCase
{
    private const ODESA = [
        'name' => 'Одеса', 'name_tr' => 'Odesa', 'name_sinoptik' => 'одеса', 'name_pl' => 'odesa', 'cid_pl' => 67579,
    ];
    private const KYIV = [
        'name' => 'Київ', 'name_tr' => 'Kyiv', 'name_sinoptik' => 'київ', 'name_pl' => 'kijow', 'cid_pl' => 60664,
    ];

    public function testInteriaStoresThePageOfTheRequestedCity(): void
    {
        $this->collect(new Interia($this->client($this->fixture('interia-odesa-2026-12-30.html')), $this->model()), self::ODESA);

        $this->assertSame([6, 8, 8, 9, 9, 9, 8, 6], array_column($this->rows, 'max_temp'));
        $this->assertSame([4, 6, 6, 7, 7, 5, 3, 0], array_column($this->rows, 'min_temp'));
    }

    public function testInteriaRejectsMainvilliersForOdesa(): void
    {
        // Interia finds the city by id and ignores the name: 63090 is Mainvilliers, France.
        $city = ['cid_pl' => 63090] + self::ODESA;
        $this->assertRejected(new Interia($this->client($this->fixture('interia-mainvilliers-2026-12-30.html')), $this->model()), $city);
    }

    public function testMeteoprogStoresOnlyTheRequestedCity(): void
    {
        $page = $this->fixture('meteoprog-kyiv-2026-12-30.html');

        $this->assertRejected(new Meteoprog($this->client($page), $this->model()), self::ODESA);

        $this->collect(new Meteoprog($this->client($page), $this->model()), self::KYIV);
        $this->assertCount(7, $this->rows);
    }

    public function testSinoptikStoresOnlyTheRequestedCity(): void
    {
        $page = $this->fixture('sinoptik-kyiv-2026-12-30.html');

        $this->assertRejected(new SinoptikUa($this->client($page), $this->model()), self::ODESA);

        $this->collect(new SinoptikUa($this->client($page), $this->model()), self::KYIV);
        $this->assertCount(7, $this->rows);
    }

    private function collect(ISiteHelper $source, array $city): void
    {
        $source->buildQuery($city);
        $source->addWeatherData();
    }

    private function assertRejected(ISiteHelper $source, array $city): void
    {
        try {
            $this->collect($source, $city);
            $this->fail('The page of another city was accepted');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('got the page of another city', $e->getMessage());
        }
        $this->assertSame([], $this->rows);
    }
}
