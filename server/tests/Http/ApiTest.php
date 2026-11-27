<?php

declare(strict_types=1);

namespace App\Tests\Http;

use App\Alerts\AlertEngine;
use App\Database;
use App\Forecast\ForecastCache;
use App\Forecast\ForecastService;
use App\Forecast\UpstreamException;
use App\Http\Api;
use App\Tests\Support\FakeClock;
use App\Tests\Support\FakeProvider;
use PHPUnit\Framework\TestCase;

final class ApiTest extends TestCase
{
    private FakeProvider $provider;
    private Api $api;

    protected function setUp(): void
    {
        $this->provider = new FakeProvider();
        $pdo = Database::connect(':memory:');
        $this->api = new Api(new ForecastService($this->provider, new ForecastCache($pdo), new AlertEngine(), new FakeClock(1_800_000_000)));
    }

    public function testForecastOk(): void
    {
        $res = $this->api->handle('GET', '/api/forecast', ['lat' => '38.71', 'lon' => '-9.14']);

        self::assertSame(200, $res->status);
        self::assertSame(38.71, $res->body['location']['latitude']);
        self::assertNotEmpty($res->body['alerts']);
    }

    public function testInvalidCoordinatesAre400(): void
    {
        $res = $this->api->handle('GET', '/api/forecast', ['lat' => '100', 'lon' => '0']);

        self::assertSame(400, $res->status);
        self::assertSame('invalid_request', $res->body['error']);
        self::assertStringContainsString('latitude', $res->body['message']);
    }

    public function testMissingCoordinatesAre400(): void
    {
        self::assertSame(400, $this->api->handle('GET', '/api/forecast')->status);
    }

    public function testUpstreamDownWithoutCacheIs503WithExplanation(): void
    {
        $this->provider->failWith = new UpstreamException('Sem resposta da Open-Meteo (timeout).');

        $res = $this->api->handle('GET', '/api/forecast', ['lat' => '38.71', 'lon' => '-9.14']);

        self::assertSame(503, $res->status);
        self::assertSame('upstream_unavailable', $res->body['error']);
        self::assertStringContainsString('Open-Meteo', $res->body['message']);
    }

    public function testUnknownRouteIs404(): void
    {
        self::assertSame(404, $this->api->handle('GET', '/api/nada')->status);
        self::assertSame(404, $this->api->handle('POST', '/api/forecast')->status);
    }
}
