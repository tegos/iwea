<?php

namespace Iwea\Weather;

use GuzzleHttp\Client;
use Iwea\Core\{Model, Locale};
use Symfony\Component\DomCrawler\Crawler;

class Meteoprog implements ISiteHelper
{
    private const MAX_DAYS = 7;

    private const MONTHS = [
        'січня' => 1, 'лютого' => 2, 'березня' => 3, 'квітня' => 4,
        'травня' => 5, 'червня' => 6, 'липня' => 7, 'серпня' => 8,
        'вересня' => 9, 'жовтня' => 10, 'листопада' => 11, 'грудня' => 12,
    ];

    private Client $client;
    private Model $model;
    private string $url = '';
    private int $siteId = 0;
    private int $cityId = 0;

    public function __construct(?Client $client = null, ?Model $model = null)
    {
        $this->client = $client ?? new Client([
            'timeout'         => 15,
            'allow_redirects' => true,
            'headers'         => ['User-Agent' => 'Mozilla/5.0 (compatible; iWea/2.0)'],
        ]);
        $this->model = $model ?? new Model();
    }

    public function setSiteId(int $id): void
    {
        $this->siteId = $id;
    }

    public function setCityId(int $id): void
    {
        $this->cityId = $id;
    }

    public function buildQuery(array $city): void
    {
        $this->url = 'https://www.meteoprog.com/ua/weather/' . $city['name_tr'] . '/';
    }

    public function addWeatherData(): void
    {
        try {
            $html = $this->client->get($this->url)->getBody()->getContents();
            $this->assertRequestedCity($html);

            foreach (self::parseForecast($html, Locale::today()) as $day) {
                $this->model->addWeatherRecord([
                    'site_id'  => $this->siteId,
                    'city_id'  => $this->cityId,
                    'date'     => $day['date'],
                    'min_temp' => $day['min'],
                    'max_temp' => $day['max'],
                ]);
            }
        } catch (\Throwable $e) {
            error_log('Meteoprog: ' . $e->getMessage());
        }
    }

    private function assertRequestedCity(string $html): void
    {
        $canonical = (new Crawler($html))->filter('link[rel="canonical"]');
        $url       = $canonical->count() > 0 ? (string) $canonical->attr('href') : '';

        if ($url !== $this->url) {
            throw new \RuntimeException("asked for {$this->url}, got the page of another city: {$url}");
        }
    }

    /**
     * Reads the day tabs of the city page. Each tab holds four spans:
     * day name, date ("30 грудня"), day temperature, night temperature.
     *
     * @return list<array{date: string, min: int, max: int}>
     * @throws \RuntimeException when the markup is not the expected one
     */
    public static function parseForecast(string $html, \DateTimeInterface $today): array
    {
        $tabs = (new Crawler($html))->filter('button[data-tab-target^="day-"]');
        if ($tabs->count() === 0) {
            throw new \RuntimeException('day tabs not found');
        }

        return $tabs->slice(0, self::MAX_DAYS)->each(function (Crawler $tab) use ($today): array {
            $spans = $tab->filter('span')->each(fn(Crawler $span): string => trim($span->text()));
            if (count($spans) !== 4) {
                throw new \RuntimeException('unexpected day tab: ' . implode(' | ', $spans));
            }

            // The higher value is not always the day one: nights can be warmer.
            $temps = [self::parseTemperature($spans[2]), self::parseTemperature($spans[3])];

            return [
                'date' => self::parseDate($spans[1], $today),
                'min'  => min($temps),
                'max'  => max($temps),
            ];
        });
    }

    private static function parseTemperature(string $text): int
    {
        if (!preg_match('/^([+-]?\d+)°C$/u', $text, $m)) {
            throw new \RuntimeException("unexpected temperature: {$text}");
        }
        return (int) $m[1];
    }

    private static function parseDate(string $text, \DateTimeInterface $today): string
    {
        if (!preg_match('/^(\d{1,2}) (\S+)$/u', $text, $m) || !isset(self::MONTHS[$m[2]])) {
            throw new \RuntimeException("unexpected date: {$text}");
        }

        // The page gives no year: take the one that puts the date closest to today.
        $month = self::MONTHS[$m[2]];
        $year  = (int) $today->format('Y');
        $shift = $month - (int) $today->format('n');
        if ($shift < -6) {
            $year++;
        } elseif ($shift > 6) {
            $year--;
        }

        return sprintf('%04d-%02d-%02d', $year, $month, (int) $m[1]);
    }
}
