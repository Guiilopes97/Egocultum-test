<?php

declare(strict_types=1);

namespace App\Tests\Alerts;

use App\Alerts\Alert;
use App\Alerts\AlertEngine;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AlertEngineTest extends TestCase
{
    private AlertEngine $engine;

    protected function setUp(): void
    {
        $this->engine = new AlertEngine();
    }

    /**
     * Constrói um "daily" a partir de [min, precipitação] por dia, a começar em 2026-01-01.
     *
     * @param list<array{0:mixed,1:mixed}> $days
     * @return array<string,list<mixed>>
     */
    private static function daily(array $days): array
    {
        $daily = ['time' => [], 'temperature_2m_min' => [], 'precipitation_sum' => []];
        foreach ($days as $i => [$min, $p]) {
            $daily['time'][] = sprintf('2026-01-%02d', $i + 1);
            $daily['temperature_2m_min'][] = $min;
            $daily['precipitation_sum'][] = $p;
        }

        return $daily;
    }

    /** @return list<array{string,string,string,?float,int}> */
    private function alerts(array $daily, ?string $type = null): array
    {
        $alerts = $this->engine->evaluate($daily);
        if ($type !== null) {
            $alerts = array_values(array_filter($alerts, fn (Alert $a) => $a->type === $type));
        }

        return array_map(fn (Alert $a) => [$a->type, $a->start, $a->end, $a->value, $a->days], $alerts);
    }

    // --- Geada ---------------------------------------------------------------

    /** @return iterable<string,array{mixed,bool}> */
    public static function frostCases(): iterable
    {
        yield 'abaixo de zero' => [-3.5, true];
        yield 'exatamente 0' => [0.0, true];
        yield 'zero inteiro' => [0, true];
        yield 'logo acima' => [0.1, false];
        yield 'positivo' => [4.0, false];
        yield 'null' => [null, false];
        yield 'texto' => ['-2', false];
    }

    #[DataProvider('frostCases')]
    public function testFrostThreshold(mixed $min, bool $expected): void
    {
        $alerts = $this->alerts(self::daily([[$min, 5.0]]), Alert::FROST);

        self::assertSame($expected, $alerts !== []);
    }

    public function testFrostIsOneAlertPerDay(): void
    {
        $alerts = $this->alerts(self::daily([[-1.0, 5], [2.0, 5], [0.0, 5], [-4.0, 5]]), Alert::FROST);

        self::assertSame([
            [Alert::FROST, '2026-01-01', '2026-01-01', -1.0, 1],
            [Alert::FROST, '2026-01-03', '2026-01-03', 0.0, 1],
            [Alert::FROST, '2026-01-04', '2026-01-04', -4.0, 1],
        ], $alerts);
    }

    // --- Chuva forte ---------------------------------------------------------

    /** @return iterable<string,array{mixed,bool}> */
    public static function heavyRainCases(): iterable
    {
        yield 'exatamente 20' => [20.0, true];
        yield '20 inteiro' => [20, true];
        yield 'muito acima' => [55.3, true];
        yield 'logo abaixo' => [19.9, false];
        yield 'null' => [null, false];
    }

    #[DataProvider('heavyRainCases')]
    public function testHeavyRainThreshold(mixed $p, bool $expected): void
    {
        $alerts = $this->alerts(self::daily([[10.0, $p]]), Alert::HEAVY_RAIN);

        self::assertSame($expected, $alerts !== []);
    }

    public function testHeavyRainIsOneAlertPerDay(): void
    {
        $alerts = $this->alerts(self::daily([[10, 25.0], [10, 30.0], [10, 2.0]]), Alert::HEAVY_RAIN);

        self::assertSame([
            [Alert::HEAVY_RAIN, '2026-01-01', '2026-01-01', 25.0, 1],
            [Alert::HEAVY_RAIN, '2026-01-02', '2026-01-02', 30.0, 1],
        ], $alerts);
    }

    // --- Seca ----------------------------------------------------------------

    public function testFourDryDaysIsNotDrought(): void
    {
        $alerts = $this->alerts(self::daily([[10, 0], [10, 0], [10, 0], [10, 0], [10, 5]]), Alert::DROUGHT);

        self::assertSame([], $alerts);
    }

    public function testFiveDryDaysIsOneDroughtWithFirstAndLastDay(): void
    {
        $alerts = $this->alerts(self::daily([[10, 3], [10, 0], [10, 0.5], [10, 0.99], [10, 0], [10, 0], [10, 1.0]]), Alert::DROUGHT);

        self::assertSame([[Alert::DROUGHT, '2026-01-02', '2026-01-06', null, 5]], $alerts);
    }

    public function testDroughtRunningUntilTheLastDayIsReported(): void
    {
        $alerts = $this->alerts(self::daily([[10, 5], [10, 0], [10, 0], [10, 0], [10, 0], [10, 0], [10, 0]]), Alert::DROUGHT);

        self::assertSame([[Alert::DROUGHT, '2026-01-02', '2026-01-07', null, 6]], $alerts);
    }

    public function testOneMillimetreIsNotADryDay(): void
    {
        $alerts = $this->alerts(self::daily([[10, 0], [10, 0], [10, 1.0], [10, 0], [10, 0], [10, 0]]), Alert::DROUGHT);

        self::assertSame([], $alerts);
    }

    public function testNullBreaksDroughtPeriod(): void
    {
        // 3 + null + 3 = 6 dias "secos" mas nenhum período tem 5.
        $alerts = $this->alerts(self::daily([[10, 0], [10, 0], [10, 0], [10, null], [10, 0], [10, 0], [10, 0]]), Alert::DROUGHT);

        self::assertSame([], $alerts);
    }

    public function testSeveralDroughtPeriods(): void
    {
        $days = array_merge(
            array_fill(0, 5, [10, 0]),
            [[10, 12]],
            array_fill(0, 6, [10, 0.2]),
        );

        $alerts = $this->alerts(self::daily($days), Alert::DROUGHT);

        self::assertSame([
            [Alert::DROUGHT, '2026-01-01', '2026-01-05', null, 5],
            [Alert::DROUGHT, '2026-01-07', '2026-01-12', null, 6],
        ], $alerts);
    }

    // --- Dados incompletos ---------------------------------------------------

    public function testEmptyOrMissingDataProducesNoAlertsAndNoErrors(): void
    {
        self::assertSame([], $this->engine->evaluate([]));
        self::assertSame([], $this->engine->evaluate(['time' => []]));
        self::assertSame([], $this->engine->evaluate(['time' => ['2026-01-01'], 'precipitation_sum' => 'x']));
    }

    public function testShorterSeriesAreTreatedAsMissingValues(): void
    {
        $daily = [
            'time' => ['2026-01-01', '2026-01-02', '2026-01-03', '2026-01-04', '2026-01-05'],
            'temperature_2m_min' => [-1.0],
            'precipitation_sum' => [0, 0, 0, 0],
        ];

        self::assertSame([[Alert::FROST, '2026-01-01', '2026-01-01', -1.0, 1]], $this->alerts($daily));
    }

    // --- Ficheiro de exemplo do enunciado ------------------------------------

    public function testExampleFile(): void
    {
        $json = json_decode((string) file_get_contents(__DIR__ . '/../../../exemplo.json'), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame([
            [Alert::FROST, '2026-12-03', '2026-12-03', 0.0, 1],
            [Alert::FROST, '2026-12-04', '2026-12-04', -1.2, 1],
            [Alert::HEAVY_RAIN, '2026-12-06', '2026-12-06', 22.4, 1],
            [Alert::HEAVY_RAIN, '2026-12-07', '2026-12-07', 20.0, 1],
            [Alert::DROUGHT, '2026-12-01', '2026-12-05', null, 5],
        ], $this->alerts($json['daily']));
    }
}
