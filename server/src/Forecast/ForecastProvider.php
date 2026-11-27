<?php

declare(strict_types=1);

namespace App\Forecast;

interface ForecastProvider
{
    /**
     * Devolve a resposta da Open-Meteo já descodificada, com pelo menos "daily.time".
     *
     * @return array<string,mixed>
     * @throws UpstreamException
     */
    public function fetch(Coordinates $coordinates): array;
}
