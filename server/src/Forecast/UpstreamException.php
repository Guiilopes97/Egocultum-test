<?php

declare(strict_types=1);

namespace App\Forecast;

use RuntimeException;

/** A Open-Meteo não respondeu, respondeu com erro ou com dados inválidos. */
final class UpstreamException extends RuntimeException
{
}
