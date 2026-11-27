<?php

declare(strict_types=1);

namespace App\Tests\Forecast;

use App\Forecast\Coordinates;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CoordinatesTest extends TestCase
{
    public function testRoundsToTwoDecimals(): void
    {
        $c = Coordinates::fromInput('38.7169', '-9.1399');

        self::assertSame(38.72, $c->latitude);
        self::assertSame(-9.14, $c->longitude);
        self::assertSame('38.72,-9.14', $c->cacheKey());
    }

    public function testAcceptsCommaAsDecimalSeparator(): void
    {
        self::assertSame('38.71,-9.14', Coordinates::fromInput('38,71', ' -9,14 ')->cacheKey());
    }

    public function testNegativeZeroHasTheSameKeyAsZero(): void
    {
        self::assertSame('0.00,0.00', Coordinates::fromInput(-0.001, -0.004)->cacheKey());
    }

    public function testLimitsAreInclusive(): void
    {
        self::assertSame('-90.00,180.00', Coordinates::fromInput(-90, 180)->cacheKey());
    }

    /** @return iterable<string,array{mixed,mixed}> */
    public static function invalidInputs(): iterable
    {
        yield 'latitude em falta' => [null, '1'];
        yield 'latitude vazia' => ['', '1'];
        yield 'texto' => ['abc', '1'];
        yield 'latitude > 90' => ['90.01', '1'];
        yield 'longitude < -180' => ['1', '-180.5'];
        yield 'array' => [[1], '1'];
        yield 'NaN' => ['NAN', '1'];
    }

    #[DataProvider('invalidInputs')]
    public function testRejectsInvalidInput(mixed $lat, mixed $lon): void
    {
        $this->expectException(InvalidArgumentException::class);
        Coordinates::fromInput($lat, $lon);
    }
}
