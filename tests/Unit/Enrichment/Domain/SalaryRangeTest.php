<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enrichment\Domain;

use App\Enrichment\Domain\SalaryRange;
use Brick\Money\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SalaryRangeTest extends TestCase
{
    public function testKeepsBothBounds(): void
    {
        $min = Money::of('4000', 'EUR');
        $max = Money::of('5500.50', 'EUR');

        $range = new SalaryRange($min, $max);

        self::assertSame($min, $range->min);
        self::assertSame($max, $range->max);
    }

    public function testAcceptsEqualBoundsAsFixedSalary(): void
    {
        $range = new SalaryRange(Money::of(5000, 'USD'), Money::of(5000, 'USD'));

        self::assertNotNull($range->min);
        self::assertNotNull($range->max);
        self::assertTrue($range->min->isEqualTo($range->max));
    }

    public function testAcceptsOnlyMinimum(): void
    {
        $range = new SalaryRange(Money::of(5000, 'EUR'), null);

        self::assertNull($range->max);
    }

    public function testAcceptsOnlyMaximum(): void
    {
        $range = new SalaryRange(null, Money::of(5000, 'EUR'));

        self::assertNull($range->min);
    }

    public function testRejectsMissingBothBounds(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('A salary range needs at least one bound.');

        new SalaryRange(null, null);
    }

    /**
     * @return iterable<string, array{?Money, ?Money, string}>
     */
    public static function provideNonPositiveBounds(): iterable
    {
        yield 'zero minimum' => [Money::of(0, 'EUR'), null, 'The minimum salary must be positive, got EUR 0.00.'];
        yield 'negative minimum' => [Money::of(-1, 'EUR'), Money::of(100, 'EUR'), 'The minimum salary must be positive, got EUR -1.00.'];
        yield 'zero maximum' => [null, Money::of(0, 'EUR'), 'The maximum salary must be positive, got EUR 0.00.'];
        yield 'negative maximum' => [null, Money::of('-0.01', 'EUR'), 'The maximum salary must be positive, got EUR -0.01.'];
    }

    #[DataProvider('provideNonPositiveBounds')]
    public function testRejectsNonPositiveBound(?Money $min, ?Money $max, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs($message);

        new SalaryRange($min, $max);
    }

    public function testRejectsDifferentCurrencies(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The salary bounds must share one currency, got EUR and USD.');

        new SalaryRange(Money::of(4000, 'EUR'), Money::of(5000, 'USD'));
    }

    public function testRejectsMinimumGreaterThanMaximum(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The minimum salary EUR 5000.01 is greater than the maximum EUR 5000.00.');

        new SalaryRange(Money::of('5000.01', 'EUR'), Money::of(5000, 'EUR'));
    }
}
