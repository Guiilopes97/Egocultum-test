<?php

declare(strict_types=1);

namespace App\Forecast;

use InvalidArgumentException;

/**
 * Coordenadas já validadas e arredondadas a 2 casas decimais (~1,1 km).
 *
 * O arredondamento define "a mesma localização" para a cache: dois pedidos
 * cujas coordenadas arredondam para o mesmo par partilham a entrada.
 */
final class Coordinates
{
    public const PRECISION = 2;

    private function __construct(
        public readonly float $latitude,
        public readonly float $longitude,
    ) {
    }

    /** @throws InvalidArgumentException com uma mensagem para mostrar ao utilizador */
    public static function fromInput(mixed $lat, mixed $lon): self
    {
        $latitude = self::parse($lat, 'latitude', 90.0);
        $longitude = self::parse($lon, 'longitude', 180.0);

        return new self(self::round($latitude), self::round($longitude));
    }

    public function cacheKey(): string
    {
        return sprintf('%.2f,%.2f', $this->latitude, $this->longitude);
    }

    private static function parse(mixed $value, string $name, float $limit): float
    {
        if (is_string($value)) {
            $value = trim(str_replace(',', '.', $value));
        }
        if ($value === null || $value === '' || !is_numeric($value)) {
            throw new InvalidArgumentException("A {$name} tem de ser um número.");
        }

        $number = (float) $value;
        if (!is_finite($number) || $number < -$limit || $number > $limit) {
            throw new InvalidArgumentException(sprintf('A %s tem de estar entre -%d e %d.', $name, $limit, $limit));
        }

        return $number;
    }

    private static function round(float $value): float
    {
        $rounded = round($value, self::PRECISION);

        return $rounded == 0.0 ? 0.0 : $rounded; // evita "-0.00" na chave
    }
}
