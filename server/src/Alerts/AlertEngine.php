<?php

declare(strict_types=1);

namespace App\Alerts;

/**
 * Regras dos alertas, aplicadas aos valores diários da Open-Meteo.
 *
 * Recebe o objeto "daily" da resposta (arrays paralelos indexados por dia).
 * Um valor em falta (null, ausente ou não numérico) nunca gera alerta
 * e, na seca, interrompe o período.
 */
final class AlertEngine
{
    public const FROST_MAX_C = 0.0;          // mínima <= 0 °C
    public const HEAVY_RAIN_MIN_MM = 20.0;   // precipitação >= 20 mm
    public const DRY_DAY_MAX_MM = 1.0;       // dia seco: precipitação < 1 mm
    public const DROUGHT_MIN_DAYS = 5;       // 5 ou mais dias secos seguidos

    /**
     * @param array<string,mixed> $daily
     * @return list<Alert> geada, depois chuva forte, depois seca; cada grupo por data
     */
    public function evaluate(array $daily): array
    {
        $dates = is_array($daily['time'] ?? null) ? array_values($daily['time']) : [];
        $minTemps = self::series($daily, 'temperature_2m_min');
        $precip = self::series($daily, 'precipitation_sum');

        $frost = [];
        $rain = [];
        $drought = [];
        $runStart = null;
        $runLength = 0;

        foreach ($dates as $i => $date) {
            if (!is_string($date)) {
                // Dia sem data: não dá para reportar, mas parte o período de seca.
                $this->closeDrought($drought, $dates, $runStart, $runLength, $i - 1);
                continue;
            }

            $min = $minTemps[$i] ?? null;
            if ($min !== null && $min <= self::FROST_MAX_C) {
                $frost[] = new Alert(Alert::FROST, $date, $date, $min);
            }

            $p = $precip[$i] ?? null;
            if ($p !== null && $p >= self::HEAVY_RAIN_MIN_MM) {
                $rain[] = new Alert(Alert::HEAVY_RAIN, $date, $date, $p);
            }

            if ($p !== null && $p < self::DRY_DAY_MAX_MM) {
                $runStart ??= $i;
                $runLength++;
            } else {
                $this->closeDrought($drought, $dates, $runStart, $runLength, $i - 1);
            }
        }
        $this->closeDrought($drought, $dates, $runStart, $runLength, count($dates) - 1);

        return [...$frost, ...$rain, ...$drought];
    }

    /**
     * @param list<Alert> $drought
     * @param list<mixed> $dates
     */
    private function closeDrought(array &$drought, array $dates, ?int &$runStart, int &$runLength, int $lastIndex): void
    {
        if ($runStart !== null && $runLength >= self::DROUGHT_MIN_DAYS) {
            $drought[] = new Alert(Alert::DROUGHT, $dates[$runStart], $dates[$lastIndex], null, $runLength);
        }
        $runStart = null;
        $runLength = 0;
    }

    /**
     * Normaliza uma série: tudo o que não for número passa a null.
     *
     * @param array<string,mixed> $daily
     * @return list<?float>
     */
    private static function series(array $daily, string $key): array
    {
        $values = $daily[$key] ?? null;
        if (!is_array($values)) {
            return [];
        }

        return array_map(
            static fn ($v) => is_int($v) || is_float($v) ? (float) $v : null,
            array_values($values),
        );
    }
}
