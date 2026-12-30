<?php

namespace Iwea\Weather;

use Iwea\Logger\Logger;

/**
 * Collects the forecasts of every source for every city. A failure of one
 * source or city is logged as an error and does not stop the others.
 */
class ForecastSync
{
    private const TAG = 'CRON';

    public function __construct(private Logger $logger)
    {
    }

    /**
     * @param list<array> $sites  rows of the site table
     * @param list<array> $cities rows of the city table
     * @param \Closure(string): ISiteHelper $adapterFor
     * @return list<string> names of the sources that stored a forecast for at least one city
     */
    public function run(array $sites, array $cities, \Closure $adapterFor): array
    {
        $synced = [];
        foreach ($sites as $site) {
            $this->logger->i(self::TAG, "Site: {$site['name']}");
            $adapter = $adapterFor($site['name']);
            $stored  = 0;

            foreach ($cities as $city) {
                try {
                    $adapter->buildQuery($city);
                    $adapter->setSiteId((int) $site['id']);
                    $adapter->setCityId((int) $city['id']);
                    $days = $adapter->addWeatherData();
                    if ($days === 0) {
                        throw new \RuntimeException('no forecast days stored');
                    }
                    $stored += $days;
                } catch (\Throwable $e) {
                    $this->error("{$site['name']}, {$city['name']}: {$e->getMessage()}");
                }
            }

            if ($stored > 0) {
                $synced[] = $site['name'];
            }
        }
        return $synced;
    }

    private function error(string $message): void
    {
        // Guzzle puts the full URL into its messages, API keys included.
        $message = preg_replace('/\b(appid|key|client_id|client_secret)=[^&\s`]+/', '$1=***', $message);

        $this->logger->e(self::TAG, $message);
        error_log($message);
    }
}
