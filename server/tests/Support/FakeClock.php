<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Clock;

/** Relógio controlado pelos testes. */
final class FakeClock implements Clock
{
    public function __construct(private int $now)
    {
    }

    public function now(): int
    {
        return $this->now;
    }

    public function advance(int $seconds): void
    {
        $this->now += $seconds;
    }
}
