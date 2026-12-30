<?php

namespace Iwea\Weather;

interface ISiteHelper
{
    public function buildQuery(array $city): void;
    public function setSiteId(int $id): void;
    public function setCityId(int $id): void;

    /**
     * Fetches the forecast and stores it.
     *
     * @return int number of days stored
     * @throws \Throwable when the source gives no usable forecast
     */
    public function addWeatherData(): int;
}
