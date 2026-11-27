<?php

declare(strict_types=1);

namespace App\Forecast;

use PDO;

/** Respostas da Open-Meteo guardadas em SQLite, por chave de localização. */
final class ForecastCache
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array{payload: array<string,mixed>, fetchedAt: int}|null */
    public function get(string $key): ?array
    {
        $stmt = $this->pdo->prepare('SELECT payload, fetched_at FROM forecast_cache WHERE cache_key = ?');
        $stmt->execute([$key]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }

        $payload = json_decode((string) $row['payload'], true);
        if (!is_array($payload)) {
            return null; // entrada corrompida: trata-se como inexistente
        }

        return ['payload' => $payload, 'fetchedAt' => (int) $row['fetched_at']];
    }

    /** @param array<string,mixed> $payload */
    public function put(string $key, array $payload, int $fetchedAt): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO forecast_cache (cache_key, payload, fetched_at) VALUES (?, ?, ?)
             ON CONFLICT (cache_key) DO UPDATE SET payload = excluded.payload, fetched_at = excluded.fetched_at'
        );
        $stmt->execute([$key, json_encode($payload, JSON_THROW_ON_ERROR), $fetchedAt]);
    }
}
