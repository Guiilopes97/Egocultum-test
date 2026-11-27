<?php

declare(strict_types=1);

namespace App\Alerts;

/**
 * Um alerta gerado a partir da previsão diária.
 *
 * Geada e chuva forte são de um só dia (start === end) e trazem o valor que os disparou.
 * Seca é um período: start/end são o primeiro e o último dia, days é o comprimento.
 */
final class Alert
{
    public const FROST = 'geada';
    public const HEAVY_RAIN = 'chuva_forte';
    public const DROUGHT = 'seca';

    public function __construct(
        public readonly string $type,
        public readonly string $start,
        public readonly string $end,
        public readonly ?float $value = null,
        public readonly int $days = 1,
    ) {
    }

    /** @return array{type:string,start:string,end:string,value:?float,days:int,message:string} */
    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'start' => $this->start,
            'end' => $this->end,
            'value' => $this->value,
            'days' => $this->days,
            'message' => $this->message(),
        ];
    }

    public function message(): string
    {
        return match ($this->type) {
            self::FROST => sprintf('Geada: mínima de %s °C', self::fmt($this->value)),
            self::HEAVY_RAIN => sprintf('Chuva forte: %s mm', self::fmt($this->value)),
            self::DROUGHT => sprintf('Seca: %d dias seguidos com menos de 1 mm', $this->days),
            default => $this->type,
        };
    }

    private static function fmt(?float $v): string
    {
        return $v === null ? '—' : number_format($v, 1, '.', '');
    }
}
