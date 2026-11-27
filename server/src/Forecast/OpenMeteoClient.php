<?php

declare(strict_types=1);

namespace App\Forecast;

use JsonException;

final class OpenMeteoClient implements ForecastProvider
{
    public const DEFAULT_URL = 'https://api.open-meteo.com/v1/forecast';
    public const DAILY = 'temperature_2m_min,temperature_2m_max,precipitation_sum';

    public function __construct(
        private readonly string $baseUrl = self::DEFAULT_URL,
        private readonly int $forecastDays = 10,
        private readonly int $timeoutSeconds = 6,
    ) {
    }

    public function fetch(Coordinates $coordinates): array
    {
        $url = $this->baseUrl . '?' . http_build_query([
            'latitude' => $coordinates->latitude,
            'longitude' => $coordinates->longitude,
            'daily' => self::DAILY,
            'timezone' => 'auto',
            'forecast_days' => $this->forecastDays,
        ]);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => min(3, $this->timeoutSeconds),
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_USERAGENT => 'alertas-meteo/1.0',
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($body === false) {
            throw new UpstreamException("Sem resposta da Open-Meteo ({$curlError}).");
        }

        try {
            $data = json_decode((string) $body, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new UpstreamException("A Open-Meteo devolveu uma resposta inválida (HTTP {$status}).");
        }

        if ($status !== 200 || !is_array($data)) {
            $reason = is_array($data) && is_string($data['reason'] ?? null) ? ": {$data['reason']}" : '';
            throw new UpstreamException("A Open-Meteo devolveu um erro (HTTP {$status}){$reason}.");
        }

        if (!is_array($data['daily']['time'] ?? null)) {
            throw new UpstreamException('A resposta da Open-Meteo não traz a previsão diária.');
        }

        return $data;
    }
}
