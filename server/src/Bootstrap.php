<?php

declare(strict_types=1);

namespace App;

use App\Alerts\AlertEngine;
use App\Favorites\FavoritesRepository;
use App\Forecast\ForecastCache;
use App\Forecast\ForecastService;
use App\Forecast\OpenMeteoClient;
use App\Http\Api;

/** Monta a aplicação a partir de variáveis de ambiente. */
final class Bootstrap
{
    public static function api(): Api
    {
        $dbPath = self::env('DB_PATH', dirname(__DIR__, 2) . '/data/app.sqlite');
        $pdo = Database::connect($dbPath);
        $clock = new SystemClock();

        $forecasts = new ForecastService(
            new OpenMeteoClient(
                self::env('OPEN_METEO_URL', OpenMeteoClient::DEFAULT_URL),
                (int) self::env('FORECAST_DAYS', '10'),
                (int) self::env('OPEN_METEO_TIMEOUT', '6'),
            ),
            new ForecastCache($pdo),
            new AlertEngine(),
            $clock,
            (int) self::env('CACHE_TTL_SECONDS', (string) ForecastService::TTL_SECONDS),
        );

        return new Api($forecasts, new FavoritesRepository($pdo, $clock));
    }

    private static function env(string $name, string $default): string
    {
        $value = getenv($name);

        return $value === false || $value === '' ? $default : $value;
    }
}
