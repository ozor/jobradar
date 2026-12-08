<?php

declare(strict_types=1);

namespace App\Tests\Unit\Ingestion\Domain;

use App\Ingestion\Domain\InvalidSalaryRange;
use App\Ingestion\Domain\SalaryRange;
use Brick\Money\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SalaryRangeTest extends TestCase
{
    /**
     * @return iterable<string, array{?Money, ?Money}>
     */
    public static function validRanges(): iterable
    {
        yield 'both bounds' => [Money::of(3000, 'EUR'), Money::of(4500, 'EUR')];
        yield 'equal bounds' => [Money::of(4000, 'EUR'), Money::of(4000, 'EUR')];
        yield 'minimum only' => [Money::of(3000, 'EUR'), null];
        yield 'maximum only' => [null, Money::of(4500, 'EUR')];
        yield 'zero minimum' => [Money::zero('EUR'), Money::of(4500, 'EUR')];
    }

    #[DataProvider('validRanges')]
    public function testKeepsTheGivenBounds(?Money $min, ?Money $max): void
    {
        $range = new SalaryRange($min, $max);

        self::assertSame($min, $range->min);
        self::assertSame($max, $range->max);
    }

    public function testCurrencyComesFromTheMinimum(): void
    {
        $range = new SalaryRange(Money::of(3000, 'USD'), Money::of(4500, 'USD'));

        self::assertSame('USD', $range->currency()->getCurrencyCode());
    }

    public function testCurrencyComesFromTheMaximumWhenTheMinimumIsUnknown(): void
    {
        $range = new SalaryRange(null, Money::of(4500, 'GBP'));

        self::assertSame('GBP', $range->currency()->getCurrencyCode());
    }

    /**
     * @return iterable<string, array{?Money, ?Money, string}>
     */
    public static function invalidRanges(): iterable
    {
        yield 'no bounds' => [null, null, 'at least a minimum or a maximum'];
        yield 'negative minimum' => [Money::of(-1, 'EUR'), Money::of(4500, 'EUR'), 'cannot be negative'];
        yield 'negative maximum' => [null, Money::of(-1, 'EUR'), 'cannot be negative'];
        yield 'different currencies' => [Money::of(3000, 'EUR'), Money::of(4500, 'USD'), 'EUR and USD'];
        yield 'minimum above maximum' => [Money::of(5000, 'EUR'), Money::of(4500, 'EUR'), 'greater than the maximum'];
    }

    #[DataProvider('invalidRanges')]
    public function testRejectsAnInvalidRange(?Money $min, ?Money $max, string $message): void
    {
        $this->expectException(InvalidSalaryRange::class);
        $this->expectExceptionMessage($message);

        new SalaryRange($min, $max);
    }
}
