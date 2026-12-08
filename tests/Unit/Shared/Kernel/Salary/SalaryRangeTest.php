<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Kernel\Salary;

use App\Shared\Kernel\Salary\InvalidSalaryRange;
use App\Shared\Kernel\Salary\SalaryPeriod;
use App\Shared\Kernel\Salary\SalaryRange;
use Brick\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SalaryRange::class)]
#[CoversClass(InvalidSalaryRange::class)]
final class SalaryRangeTest extends TestCase
{
    #[Test]
    public function itCreatesAClosedRange(): void
    {
        $range = SalaryRange::between(self::eur(50_000), self::eur(70_000), SalaryPeriod::Year);

        self::assertSameMoney(self::eur(50_000), $range->min());
        self::assertSameMoney(self::eur(70_000), $range->max());
        self::assertSame(SalaryPeriod::Year, $range->period());
        self::assertSame('EUR', $range->currency()->getCurrencyCode());
    }

    #[Test]
    public function itCreatesARangeWithOnlyAMinimum(): void
    {
        $range = SalaryRange::from(self::eur(4_000), SalaryPeriod::Month);

        self::assertSameMoney(self::eur(4_000), $range->min());
        self::assertNull($range->max());
        self::assertSame('EUR', $range->currency()->getCurrencyCode());
    }

    #[Test]
    public function itCreatesARangeWithOnlyAMaximum(): void
    {
        $range = SalaryRange::upTo(Money::of(60, 'USD'), SalaryPeriod::Hour);

        self::assertNull($range->min());
        self::assertSameMoney(Money::of(60, 'USD'), $range->max());
        self::assertSame('USD', $range->currency()->getCurrencyCode());
    }

    #[Test]
    public function itCreatesAFixedSalary(): void
    {
        $range = SalaryRange::exactly(self::eur(5_000), SalaryPeriod::Month);

        self::assertSameMoney(self::eur(5_000), $range->min());
        self::assertSameMoney(self::eur(5_000), $range->max());
    }

    #[Test]
    public function itAcceptsEqualBounds(): void
    {
        $range = SalaryRange::between(self::eur(5_000), self::eur(5_000), SalaryPeriod::Month);

        self::assertTrue($range->equals(SalaryRange::exactly(self::eur(5_000), SalaryPeriod::Month)));
    }

    #[Test]
    public function itRejectsAMinimumAboveTheMaximum(): void
    {
        $this->expectException(InvalidSalaryRange::class);
        $this->expectExceptionMessage('The salary minimum EUR 70000.00 is above the maximum EUR 50000.00.');

        SalaryRange::between(self::eur(70_000), self::eur(50_000), SalaryPeriod::Year);
    }

    #[Test]
    public function itRejectsBoundsInDifferentCurrencies(): void
    {
        $this->expectException(InvalidSalaryRange::class);
        $this->expectExceptionMessage('Salary bounds must share one currency, got EUR and USD.');

        SalaryRange::between(self::eur(50_000), Money::of(70_000, 'USD'), SalaryPeriod::Year);
    }

    /**
     * @return iterable<string, array{\Closure(Money): SalaryRange}>
     */
    public static function factories(): iterable
    {
        yield 'between, as minimum' => [static fn (Money $m): SalaryRange => SalaryRange::between($m, self::eur(1_000), SalaryPeriod::Month)];
        yield 'between, as maximum' => [static fn (Money $m): SalaryRange => SalaryRange::between(self::eur(1_000), $m, SalaryPeriod::Month)];
        yield 'from' => [static fn (Money $m): SalaryRange => SalaryRange::from($m, SalaryPeriod::Month)];
        yield 'upTo' => [static fn (Money $m): SalaryRange => SalaryRange::upTo($m, SalaryPeriod::Month)];
        yield 'exactly' => [static fn (Money $m): SalaryRange => SalaryRange::exactly($m, SalaryPeriod::Month)];
    }

    /**
     * @param \Closure(Money): SalaryRange $create
     */
    #[Test]
    #[DataProvider('factories')]
    public function itRejectsAZeroBound(\Closure $create): void
    {
        $this->expectException(InvalidSalaryRange::class);
        $this->expectExceptionMessage('A salary bound must be greater than zero, got EUR 0.00.');

        $create(self::eur(0));
    }

    /**
     * @param \Closure(Money): SalaryRange $create
     */
    #[Test]
    #[DataProvider('factories')]
    public function itRejectsANegativeBound(\Closure $create): void
    {
        $this->expectException(InvalidSalaryRange::class);
        $this->expectExceptionMessage('A salary bound must be greater than zero, got EUR -100.00.');

        $create(self::eur(-100));
    }

    /**
     * @return iterable<string, array{SalaryRange, Money, bool}>
     */
    public static function containsCases(): iterable
    {
        $closed = SalaryRange::between(self::eur(50_000), self::eur(70_000), SalaryPeriod::Year);
        $from = SalaryRange::from(self::eur(50_000), SalaryPeriod::Year);
        $upTo = SalaryRange::upTo(self::eur(70_000), SalaryPeriod::Year);

        yield 'closed: below minimum' => [$closed, self::eur(49_999), false];
        yield 'closed: at minimum' => [$closed, self::eur(50_000), true];
        yield 'closed: inside' => [$closed, self::eur(60_000), true];
        yield 'closed: at maximum' => [$closed, self::eur(70_000), true];
        yield 'closed: above maximum' => [$closed, self::eur(70_001), false];
        yield 'closed: other currency' => [$closed, Money::of(60_000, 'USD'), false];
        yield 'from: below minimum' => [$from, self::eur(49_999), false];
        yield 'from: far above minimum' => [$from, self::eur(1_000_000), true];
        yield 'upTo: above maximum' => [$upTo, self::eur(70_001), false];
        yield 'upTo: far below maximum' => [$upTo, self::eur(1), true];
    }

    #[Test]
    #[DataProvider('containsCases')]
    public function itTellsWhetherAnAmountIsInside(SalaryRange $range, Money $amount, bool $expected): void
    {
        self::assertSame($expected, $range->contains($amount));
    }

    #[Test]
    public function rangesWithTheSameBoundsAndPeriodAreEqual(): void
    {
        $range = SalaryRange::between(self::eur(50_000), self::eur(70_000), SalaryPeriod::Year);

        self::assertTrue($range->equals(SalaryRange::between(self::eur(50_000), self::eur(70_000), SalaryPeriod::Year)));
    }

    /**
     * @return iterable<string, array{SalaryRange}>
     */
    public static function differentRanges(): iterable
    {
        yield 'other minimum' => [SalaryRange::between(self::eur(55_000), self::eur(70_000), SalaryPeriod::Year)];
        yield 'other maximum' => [SalaryRange::between(self::eur(50_000), self::eur(75_000), SalaryPeriod::Year)];
        yield 'other period' => [SalaryRange::between(self::eur(50_000), self::eur(70_000), SalaryPeriod::Month)];
        yield 'other currency' => [SalaryRange::between(Money::of(50_000, 'USD'), Money::of(70_000, 'USD'), SalaryPeriod::Year)];
        yield 'open maximum' => [SalaryRange::from(self::eur(50_000), SalaryPeriod::Year)];
        yield 'open minimum' => [SalaryRange::upTo(self::eur(70_000), SalaryPeriod::Year)];
    }

    #[Test]
    #[DataProvider('differentRanges')]
    public function rangesThatDifferAreNotEqual(SalaryRange $other): void
    {
        $range = SalaryRange::between(self::eur(50_000), self::eur(70_000), SalaryPeriod::Year);

        self::assertFalse($range->equals($other));
        self::assertFalse($other->equals($range));
    }

    private static function assertSameMoney(Money $expected, ?Money $actual): void
    {
        self::assertNotNull($actual);
        self::assertTrue($expected->isSameValueAs($actual), \sprintf('Expected %s, got %s.', $expected, $actual));
    }

    private static function eur(int $amount): Money
    {
        return Money::of($amount, 'EUR');
    }
}
