<?php

namespace Iwea\Weather;

use GuzzleHttp\Client;
use Iwea\Core\Model;

class SinoptikUa implements ISiteHelper
{
    private const ATTEMPTS = 3;

    private Client $client;
    private Model $model;
    private string $url = '';
    private string $cityName = '';
    private int $siteId = 0;
    private int $cityId = 0;
    private int $days = 8;

    public function __construct(?Client $client = null, ?Model $model = null, private int $retryPause = 5)
    {
        $this->client = $client ?? new Client([
            'timeout' => 15,
            'headers' => ['User-Agent' => 'Mozilla/5.0 (compatible; iWea/2.0)'],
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
        $this->cityName = $city['name_sinoptik'];
        $this->url = 'https://ua.sinoptik.ua/' . "погода-{$this->cityName}/10-днів";
    }

    public function addWeatherData(): int
    {
        $data = json_decode($this->fetchState(), true);
        if (!isset($data['weather']['data']['forecast']) || !is_array($data['weather']['data']['forecast'])) {
            throw new \RuntimeException('forecast data not found in preloaded-state JSON');
        }

        $title = $data['weather']['data']['location']['title'] ?? '';
        if (mb_strtolower($title) !== $this->cityName) {
            throw new \RuntimeException("asked for {$this->cityName}, got the page of another city: {$title}");
        }

        $forecast = $data['weather']['data']['forecast'];
        $count    = 0;

        foreach ($forecast as $day) {
            if ($count >= 7) {
                break;
            }

            if (!isset($day['date'], $day['temperature']['max'], $day['temperature']['min'])) {
                continue;
            }

            $this->model->addWeatherRecord([
                'site_id'  => $this->siteId,
                'city_id'  => $this->cityId,
                'date'     => $day['date'],
                'min_temp' => (int) $day['temperature']['min'],
                'max_temp' => (int) $day['temperature']['max'],
            ]);

            $count++;
        }

        return $count;
    }

    /**
     * About every third answer is a 200 with an empty page: no forecast, no error.
     * The next request usually gives the full one.
     *
     * @return string JSON the page was rendered from
     */
    private function fetchState(): string
    {
        for ($attempt = 1; $attempt <= self::ATTEMPTS; $attempt++) {
            if ($attempt > 1) {
                sleep($this->retryPause);
            }
            $html = $this->client->get($this->url)->getBody()->getContents();
            if (preg_match('/<script[^>]*id="preloaded-state"[^>]*>(.*?)<\/script>/s', $html, $m)) {
                return $m[1];
            }
        }
        throw new \RuntimeException('empty page ' . self::ATTEMPTS . ' times in a row');
    }
}
