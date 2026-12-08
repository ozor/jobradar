<?php

declare(strict_types=1);

namespace App\Shared\Kernel\Salary;

use Brick\Money\Currency;
use Brick\Money\Money;

/**
 * A salary as job ads state it: "from X", "up to Y" or "X–Y", per hour, month or year.
 * At least one bound is set; all set bounds are positive and share one currency.
 */
final readonly class SalaryRange
{
    private Currency $currency;

    private function __construct(
        private ?Money $min,
        private ?Money $max,
        private SalaryPeriod $period,
    ) {
        if (null === $min && null === $max) {
            throw InvalidSalaryRange::noBounds();
        }

        $this->currency = ($min ?? $max)->getCurrency();

        foreach ([$min, $max] as $bound) {
            if (null !== $bound && !$bound->isPositive()) {
                throw InvalidSalaryRange::notPositive($bound);
            }
        }

        if (null !== $min && null !== $max) {
            if (!$min->getCurrency()->isEqualTo($max->getCurrency())) {
                throw InvalidSalaryRange::currencyMismatch($min, $max);
            }

            if ($min->isGreaterThan($max)) {
                throw InvalidSalaryRange::minAboveMax($min, $max);
            }
        }
    }

    /**
     * @throws InvalidSalaryRange
     */
    public static function between(Money $min, Money $max, SalaryPeriod $period): self
    {
        return new self($min, $max, $period);
    }

    /**
     * @throws InvalidSalaryRange
     */
    public static function from(Money $min, SalaryPeriod $period): self
    {
        return new self($min, null, $period);
    }

    /**
     * @throws InvalidSalaryRange
     */
    public static function upTo(Money $max, SalaryPeriod $period): self
    {
        return new self(null, $max, $period);
    }

    /**
     * @throws InvalidSalaryRange
     */
    public static function exactly(Money $amount, SalaryPeriod $period): self
    {
        return new self($amount, $amount, $period);
    }

    public function min(): ?Money
    {
        return $this->min;
    }

    public function max(): ?Money
    {
        return $this->max;
    }

    public function period(): SalaryPeriod
    {
        return $this->period;
    }

    public function currency(): Currency
    {
        return $this->currency;
    }

    /**
     * Whether the amount falls inside the range, bounds included. An open bound accepts any amount on its side.
     * Amounts in another currency are never inside: comparing them would need exchange rates.
     */
    public function contains(Money $amount): bool
    {
        if (!$amount->getCurrency()->isEqualTo($this->currency)) {
            return false;
        }

        if (null !== $this->min && $amount->isLessThan($this->min)) {
            return false;
        }

        return null === $this->max || !$amount->isGreaterThan($this->max);
    }

    public function equals(self $other): bool
    {
        return $this->period === $other->period
            && self::sameBound($this->min, $other->min)
            && self::sameBound($this->max, $other->max);
    }

    private static function sameBound(?Money $a, ?Money $b): bool
    {
        if (null === $a || null === $b) {
            return $a === $b;
        }

        return $a->isSameValueAs($b);
    }
}
