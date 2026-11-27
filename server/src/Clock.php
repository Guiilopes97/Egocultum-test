<?php

declare(strict_types=1);

namespace App;

/** Relógio injetável, para os testes da cache poderem "avançar o tempo". */
interface Clock
{
    /** Segundos desde a época Unix. */
    public function now(): int;
}
