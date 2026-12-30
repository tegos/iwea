<?php

use Dotenv\Dotenv;
use Iwea\Core\{Model, SyncState};
use Iwea\Logger\Logger;
use Iwea\Weather\{
    ForecastSync,
    OpenWeatherMap,
    AerisWeather,
    WorldWeatherOnline,
    OpenMeteo,
    SinoptikUa,
    Meteoprog,
    Interia,
};

require_once __DIR__ . '/vendor/autoload.php';

$dotenv = Dotenv::createImmutable(__DIR__);
$dotenv->load();
date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? 'Europe/Kyiv');

$start  = microtime(true);
$logger = new Logger(__DIR__ . '/data/logs');
$tag    = 'CRON';

$logger->i($tag, '---------------------');
$logger->i($tag, 'Cron start');

$model  = new Model();

$sourceMap = [
    'OpenWeatherMap'   => OpenWeatherMap::class,
    'AerisWeather'     => AerisWeather::class,
    'WorldWeatherOnline' => WorldWeatherOnline::class,
    'OpenMeteo'        => OpenMeteo::class,
    'SinoptikUa'       => SinoptikUa::class,
    'Meteoprog'        => Meteoprog::class,
    'Interia'          => Interia::class,
];

$synced = [];

SyncState::setRunState('run');
try {
    $model->clearCache(); // the cached lists may predate a change of the city or site table
    $cities = $model->getCities();
    $sites  = $model->getSites();

    foreach ($sites as $i => $site) {
        if (!isset($sourceMap[$site['name']])) {
            $logger->i($tag, "Skip unknown site: {$site['name']}");
            unset($sites[$i]);
        }
    }

    $synced = (new ForecastSync($logger))->run($sites, $cities, fn(string $name) => new $sourceMap[$name]());

    if (!$model->clearCache()) {
        $logger->e($tag, 'Cannot delete data/cache, pages may show the old forecast for up to 3 hours');
        error_log('Cannot delete data/cache');
    }
} catch (\Throwable $e) {
    $logger->e($tag, $e->getMessage());
    error_log($e->getMessage());
} finally {
    SyncState::setRunState('');
}

$logger->i($tag, 'Час виконання: ' . round(microtime(true) - $start, 4) . ' с.');

if ($synced === []) {
    $logger->e($tag, 'No source gave a forecast');
    exit(1);
}
