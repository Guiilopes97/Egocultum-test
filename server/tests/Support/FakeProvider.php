<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Forecast\Coordinates;
use App\Forecast\ForecastProvider;
use App\Forecast\UpstreamException;

/** Provider em memória: conta chamadas e pode simular falhas da Open-Meteo. */
final class FakeProvider implements ForecastProvider
{
    public int $calls = 0;
    public ?UpstreamException $failWith = null;

    public function fetch(Coordinates $coordinates): array
    {
        $this->calls++;
        if ($this->failWith !== null) {
            throw $this->failWith;
        }

        return [
            'latitude' => $coordinates->latitude,
            'longitude' => $coordinates->longitude,
            'timezone' => 'Europe/Lisbon',
            'elevation' => 77.0,
            'daily' => [
                'time' => ['2026-12-01', '2026-12-02', '2026-12-03'],
                'temperature_2m_min' => [-1.0, null, 5],
                'temperature_2m_max' => [8.0, 9.5, 12],
                'precipitation_sum' => [0.0, 25.1, null],
            ],
        ];
    }
}
