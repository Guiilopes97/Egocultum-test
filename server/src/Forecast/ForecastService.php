<?php

declare(strict_types=1);

namespace App\Forecast;

use App\Alerts\Alert;
use App\Alerts\AlertEngine;
use App\Clock;
use InvalidArgumentException;

/**
 * Junta cache, Open-Meteo e regras de alertas.
 *
 * - Cache fresca (< TTL): responde sem chamar a Open-Meteo.
 * - Cache expirada ou inexistente: chama a Open-Meteo e guarda.
 * - Open-Meteo falha: se houver cache (mesmo expirada) responde com ela e stale=true;
 *   se não houver, propaga a UpstreamException.
 */
final class ForecastService
{
    public const TTL_SECONDS = 3600;
    public const MAX_IMPORT_DAYS = 366;

    public function __construct(
        private readonly ForecastProvider $provider,
        private readonly ForecastCache $cache,
        private readonly AlertEngine $engine,
        private readonly Clock $clock,
        private readonly int $ttlSeconds = self::TTL_SECONDS,
    ) {
    }

    /**
     * @return array<string,mixed>
     * @throws UpstreamException quando a Open-Meteo falha e não há nada em cache
     */
    public function forecast(Coordinates $coordinates): array
    {
        $key = $coordinates->cacheKey();
        $cached = $this->cache->get($key);
        $now = $this->clock->now();

        if ($cached !== null && $now - $cached['fetchedAt'] < $this->ttlSeconds) {
            return $this->build($coordinates, $cached['payload'], $cached['fetchedAt'], 'cache');
        }

        try {
            $payload = $this->provider->fetch($coordinates);
        } catch (UpstreamException $e) {
            if ($cached === null) {
                throw $e;
            }

            return $this->build($coordinates, $cached['payload'], $cached['fetchedAt'], 'cache', $e->getMessage());
        }

        $this->cache->put($key, $payload, $now);

        return $this->build($coordinates, $payload, $now, 'open-meteo');
    }

    /**
     * Aplica as regras a uma resposta da Open-Meteo enviada pelo utilizador (ex.: exemplo.json),
     * sem cache nem chamadas à API. Devolve o mesmo formato que forecast(), com source "import".
     *
     * @param array<mixed> $payload
     * @return array<string,mixed>
     * @throws InvalidArgumentException se não tiver o formato da Open-Meteo
     */
    public function fromImport(array $payload): array
    {
        $time = $payload['daily']['time'] ?? null;
        if (!is_array($time)) {
            throw new InvalidArgumentException('O ficheiro não tem o formato da Open-Meteo: falta "daily.time".');
        }
        if (count($time) > self::MAX_IMPORT_DAYS) {
            throw new InvalidArgumentException(sprintf('O ficheiro tem demasiados dias (máximo %d).', self::MAX_IMPORT_DAYS));
        }
        $daily = $payload['daily'];

        return [
            'location' => [
                'latitude' => self::num($payload['latitude'] ?? null),
                'longitude' => self::num($payload['longitude'] ?? null),
                'timezone' => is_string($payload['timezone'] ?? null) ? $payload['timezone'] : null,
                'elevation' => self::num($payload['elevation'] ?? null),
            ],
            'days' => self::days($daily),
            'alerts' => array_map(fn (Alert $a) => $a->toArray(), $this->engine->evaluate($daily)),
            'meta' => [
                'source' => 'import',
                'stale' => false,
                'fetchedAt' => null,
                'expiresAt' => null,
                'message' => null,
                'upstreamError' => null,
            ],
        ];
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private function build(Coordinates $coordinates, array $payload, int $fetchedAt, string $source, ?string $upstreamError = null): array
    {
        $daily = is_array($payload['daily'] ?? null) ? $payload['daily'] : [];
        $stale = $upstreamError !== null;

        return [
            'location' => [
                'latitude' => $coordinates->latitude,
                'longitude' => $coordinates->longitude,
                'timezone' => is_string($payload['timezone'] ?? null) ? $payload['timezone'] : null,
                'elevation' => self::num($payload['elevation'] ?? null),
            ],
            'days' => self::days($daily),
            'alerts' => array_map(fn (Alert $a) => $a->toArray(), $this->engine->evaluate($daily)),
            'meta' => [
                'source' => $source,
                'stale' => $stale,
                'fetchedAt' => gmdate('c', $fetchedAt),
                'expiresAt' => gmdate('c', $fetchedAt + $this->ttlSeconds),
                'message' => $stale
                    ? 'A Open-Meteo não está a responder. A mostrar a última previsão guardada para este local.'
                    : null,
                'upstreamError' => $upstreamError,
            ],
        ];
    }

    /**
     * @param array<string,mixed> $daily
     * @return list<array{date:string,min:?float,max:?float,precipitation:?float}>
     */
    private static function days(array $daily): array
    {
        $dates = is_array($daily['time'] ?? null) ? array_values($daily['time']) : [];
        $col = static fn (string $k): array => is_array($daily[$k] ?? null) ? array_values($daily[$k]) : [];
        $min = $col('temperature_2m_min');
        $max = $col('temperature_2m_max');
        $precip = $col('precipitation_sum');

        $days = [];
        foreach ($dates as $i => $date) {
            if (!is_string($date)) {
                continue;
            }
            $days[] = [
                'date' => $date,
                'min' => self::num($min[$i] ?? null),
                'max' => self::num($max[$i] ?? null),
                'precipitation' => self::num($precip[$i] ?? null),
            ];
        }

        return $days;
    }

    private static function num(mixed $v): ?float
    {
        return is_int($v) || is_float($v) ? (float) $v : null;
    }
}
