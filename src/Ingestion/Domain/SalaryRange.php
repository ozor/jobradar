<?php

declare(strict_types=1);

namespace App\Ingestion\Domain;

use Brick\Money\Currency;
use Brick\Money\Money;

/**
 * A salary as a vacancy states it: a minimum, a maximum or both, in one currency.
 * An unknown bound stays null.
 */
final readonly class SalaryRange
{
    /**
     * @throws InvalidSalaryRange
     */
    public function __construct(
        public ?Money $min,
        public ?Money $max,
    ) {
        if (null === $min && null === $max) {
            throw InvalidSalaryRange::noBounds();
        }

        foreach ([$min, $max] as $amount) {
            if (null !== $amount && $amount->isNegative()) {
                throw InvalidSalaryRange::negativeAmount((string) $amount);
            }
        }

        if (null === $min || null === $max) {
            return;
        }

        if (!$min->getCurrency()->isEqualTo($max->getCurrency())) {
            throw InvalidSalaryRange::currencyMismatch($min->getCurrency()->getCurrencyCode(), $max->getCurrency()->getCurrencyCode());
        }

        if ($min->isGreaterThan($max)) {
            throw InvalidSalaryRange::minGreaterThanMax((string) $min, (string) $max);
        }
    }

    public function currency(): Currency
    {
        $amount = $this->min ?? $this->max;
        \assert(null !== $amount);

        return $amount->getCurrency();
    }
}
