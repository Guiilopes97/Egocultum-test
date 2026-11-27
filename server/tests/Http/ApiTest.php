<?php

declare(strict_types=1);

namespace App\Tests\Http;

use App\Alerts\AlertEngine;
use App\Database;
use App\Favorites\FavoritesRepository;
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
        $clock = new FakeClock(1_800_000_000);
        $this->api = new Api(
            new ForecastService($this->provider, new ForecastCache($pdo), new AlertEngine(), $clock),
            new FavoritesRepository($pdo, $clock),
        );
    }

    public function testFavoritesLifecycle(): void
    {
        self::assertSame(['favorites' => []], $this->api->handle('GET', '/api/favorites')->body);

        $created = $this->api->handle('POST', '/api/favorites', body: ['name' => '  Casa  ', 'latitude' => 38.7139, 'longitude' => '-9,1394']);
        self::assertSame(201, $created->status);
        self::assertSame(['id' => 1, 'name' => 'Casa', 'latitude' => 38.71, 'longitude' => -9.14], $created->body);

        // Mesmo local (após arredondar) → atualiza o nome, não duplica.
        $this->api->handle('POST', '/api/favorites', body: ['name' => 'Lisboa', 'latitude' => 38.71, 'longitude' => -9.14]);
        $this->api->handle('POST', '/api/favorites', body: ['name' => 'Porto', 'latitude' => 41.15, 'longitude' => -8.61]);
        $list = $this->api->handle('GET', '/api/favorites')->body['favorites'];
        self::assertSame(['Lisboa', 'Porto'], array_column($list, 'name'));

        self::assertSame(204, $this->api->handle('DELETE', '/api/favorites/1')->status);
        self::assertSame(404, $this->api->handle('DELETE', '/api/favorites/1')->status);
        self::assertCount(1, $this->api->handle('GET', '/api/favorites')->body['favorites']);
    }

    public function testImportExampleFileRunsTheRulesOnTheServer(): void
    {
        $json = json_decode((string) file_get_contents(__DIR__ . '/../../../exemplo.json'), true, flags: JSON_THROW_ON_ERROR);

        $res = $this->api->handle('POST', '/api/alerts', body: $json);

        self::assertSame(200, $res->status);
        self::assertSame(0, $this->provider->calls, 'importar não chama a Open-Meteo');
        self::assertSame('import', $res->body['meta']['source']);
        self::assertSame(38.71, $res->body['location']['latitude']);
        self::assertCount(12, $res->body['days']);
        self::assertSame(['date' => '2026-12-07', 'min' => null, 'max' => 16.0, 'precipitation' => 20.0], $res->body['days'][6]);
        self::assertSame(
            ['geada 2026-12-03', 'geada 2026-12-04', 'chuva_forte 2026-12-06', 'chuva_forte 2026-12-07', 'seca 2026-12-01'],
            array_map(fn (array $a) => "{$a['type']} {$a['start']}", $res->body['alerts']),
        );
    }

    public function testImportRejectsFilesWithoutDailyTime(): void
    {
        foreach ([null, [], ['daily' => []], ['daily' => ['time' => 'x']]] as $body) {
            $res = $this->api->handle('POST', '/api/alerts', body: $body);
            self::assertSame(400, $res->status);
            self::assertStringContainsString('daily.time', $res->body['message']);
        }

        $tooLong = $this->api->handle('POST', '/api/alerts', body: ['daily' => ['time' => array_fill(0, 367, '2026-01-01')]]);
        self::assertSame(400, $tooLong->status);
    }

    public function testFavoriteValidation(): void
    {
        $noName = $this->api->handle('POST', '/api/favorites', body: ['name' => ' ', 'latitude' => 1, 'longitude' => 1]);
        $badCoords = $this->api->handle('POST', '/api/favorites', body: ['name' => 'X', 'latitude' => 95, 'longitude' => 1]);
        $tooLong = $this->api->handle('POST', '/api/favorites', body: ['name' => str_repeat('a', 81), 'latitude' => 1, 'longitude' => 1]);
        $noBody = $this->api->handle('POST', '/api/favorites');

        foreach ([$noName, $badCoords, $tooLong, $noBody] as $res) {
            self::assertSame(400, $res->status);
        }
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
