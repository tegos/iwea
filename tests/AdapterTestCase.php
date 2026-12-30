<?php

namespace Iwea\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Iwea\Core\Model;
use PHPUnit\Framework\TestCase;

/**
 * Runs a weather adapter against saved pages: no network, no database.
 */
abstract class AdapterTestCase extends TestCase
{
    /** @var list<array> rows the adapter asked the model to store */
    protected array $rows = [];

    protected function fixture(string $name): string
    {
        return file_get_contents(__DIR__ . '/fixtures/' . $name);
    }

    protected function client(string ...$pages): Client
    {
        $responses = array_map(fn(string $page): Response => new Response(200, [], $page), $pages);

        return new Client(['handler' => HandlerStack::create(new MockHandler($responses))]);
    }

    protected function model(): Model
    {
        $model = $this->createStub(Model::class);
        $model->method('addWeatherRecord')->willReturnCallback(function (array $row): void {
            $this->rows[] = $row;
        });

        return $model;
    }
}
