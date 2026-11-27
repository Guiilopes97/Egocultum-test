<?php

declare(strict_types=1);

namespace App\Tests\Forecast;

use App\Alerts\AlertEngine;
use App\Database;
use App\Forecast\Coordinates;
use App\Forecast\ForecastCache;
use App\Forecast\ForecastService;
use App\Forecast\UpstreamException;
use App\Tests\Support\FakeClock;
use App\Tests\Support\FakeProvider;
use PHPUnit\Framework\TestCase;

final class ForecastServiceTest extends TestCase
{
    private FakeProvider $provider;
    private FakeClock $clock;
    private ForecastService $service;

    protected function setUp(): void
    {
        $this->provider = new FakeProvider();
        $this->clock = new FakeClock(1_800_000_000);
        $this->service = new ForecastService(
            $this->provider,
            new ForecastCache(Database::connect(':memory:')),
            new AlertEngine(),
            $this->clock,
        );
    }

    public function testFirstRequestCallsOpenMeteo(): void
    {
        $result = $this->service->forecast(Coordinates::fromInput('38.71', '-9.14'));

        self::assertSame(1, $this->provider->calls);
        self::assertSame('open-meteo', $result['meta']['source']);
        self::assertFalse($result['meta']['stale']);
        self::assertCount(3, $result['days']);
        self::assertSame(['date' => '2026-12-01', 'min' => -1.0, 'max' => 8.0, 'precipitation' => 0.0], $result['days'][0]);
        self::assertNull($result['days'][1]['min'], 'null da API passa como null');
        self::assertSame('geada', $result['alerts'][0]['type']);
    }

    public function testSameLocationWithinOneHourUsesCache(): void
    {
        $here = Coordinates::fromInput(38.71, -9.14);
        $this->service->forecast($here);

        $this->clock->advance(3599);
        $result = $this->service->forecast($here);

        self::assertSame(1, $this->provider->calls);
        self::assertSame('cache', $result['meta']['source']);
        self::assertFalse($result['meta']['stale']);
    }

    public function testAfterOneHourOpenMeteoIsCalledAgain(): void
    {
        $here = Coordinates::fromInput(38.71, -9.14);
        $this->service->forecast($here);

        $this->clock->advance(3600);
        $result = $this->service->forecast($here);

        self::assertSame(2, $this->provider->calls);
        self::assertSame('open-meteo', $result['meta']['source']);
    }

    public function testCoordinatesRoundingToTheSamePairShareTheCache(): void
    {
        $this->service->forecast(Coordinates::fromInput(38.7123, -9.1389));
        $this->service->forecast(Coordinates::fromInput(38.7149, -9.1351));

        self::assertSame(1, $this->provider->calls);
    }

    public function testDifferentLocationsDoNotShareTheCache(): void
    {
        $this->service->forecast(Coordinates::fromInput(38.71, -9.14));
        $this->service->forecast(Coordinates::fromInput(41.15, -8.61));

        self::assertSame(2, $this->provider->calls);
    }

    public function testUpstreamFailureServesStaleCache(): void
    {
        $here = Coordinates::fromInput(38.71, -9.14);
        $this->service->forecast($here);

        $this->clock->advance(7200);
        $this->provider->failWith = new UpstreamException('timeout');
        $result = $this->service->forecast($here);

        self::assertSame(2, $this->provider->calls);
        self::assertTrue($result['meta']['stale']);
        self::assertSame('cache', $result['meta']['source']);
        self::assertNotNull($result['meta']['message']);
        self::assertSame(gmdate('c', 1_800_000_000), $result['meta']['fetchedAt']);
        self::assertCount(3, $result['days']);
    }

    public function testUpstreamFailureWithoutCacheThrows(): void
    {
        $this->provider->failWith = new UpstreamException('timeout');

        $this->expectException(UpstreamException::class);
        $this->service->forecast(Coordinates::fromInput(38.71, -9.14));
    }

    public function testFailureDoesNotOverwriteCachedForecast(): void
    {
        $here = Coordinates::fromInput(38.71, -9.14);
        $this->service->forecast($here);
        $this->clock->advance(7200);
        $this->provider->failWith = new UpstreamException('timeout');
        $this->service->forecast($here);

        // A Open-Meteo volta: deve ser chamada de novo (a entrada continua expirada).
        $this->provider->failWith = null;
        $result = $this->service->forecast($here);

        self::assertSame(3, $this->provider->calls);
        self::assertSame('open-meteo', $result['meta']['source']);
    }
}
