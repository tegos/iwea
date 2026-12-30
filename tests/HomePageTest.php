<?php

namespace Iwea\Tests;

use Iwea\Core\{Action, Model, Template};
use PHPUnit\Framework\TestCase;

class HomePageTest extends TestCase
{
    public function testStaleForecastShowsItsAge(): void
    {
        $html = $this->home(updatedAt: time() - 5 * 86400 - 60);

        $this->assertStringContainsString('Прогноз застарів', $html);
        $this->assertStringContainsString(date('d.m.Y', time() - 5 * 86400 - 60) . ', 5 дн. тому', $html);
    }

    public function testForecastOfTheLastDailyRunHasNoNotice(): void
    {
        $this->assertStringNotContainsString('Прогноз застарів', $this->home(updatedAt: time() - 24 * 3600));
    }

    private function home(?int $updatedAt): string
    {
        $model = $this->createStub(Model::class);
        $model->method('getWeather')->willReturn([
            'categories' => ['30.12.2026'],
            'city_name'  => 'Київ',
            'series'     => [],
            'forecasts'  => [['day' => 'Середа', 'day_date' => '30.12', 'min' => 1, 'max' => 5]],
            'updated_at' => $updatedAt,
        ]);

        $view         = new Template();
        $view->header = '';
        $view->footer = '';
        (new Action($model))->home($view);

        return $view->render('home');
    }
}
