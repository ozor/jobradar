<?php

declare(strict_types=1);

namespace App\Enrichment\Domain;

use Brick\Money\Money;

/**
 * Salary range stated in a vacancy. Either bound may be unknown ("from 5000 EUR"),
 * but not both. A fixed salary is a range with min equal to max.
 */
final readonly class SalaryRange
{
    /**
     * @throws \InvalidArgumentException if no bound is given, a bound is not positive,
     *                                   the currencies differ or min is greater than max
     */
    public function __construct(
        public ?Money $min,
        public ?Money $max,
    ) {
        if (null === $min && null === $max) {
            throw new \InvalidArgumentException('A salary range needs at least one bound.');
        }

        if (null !== $min && !$min->isPositive()) {
            throw new \InvalidArgumentException(\sprintf('The minimum salary must be positive, got %s.', $min));
        }

        if (null !== $max && !$max->isPositive()) {
            throw new \InvalidArgumentException(\sprintf('The maximum salary must be positive, got %s.', $max));
        }

        if (null === $min || null === $max) {
            return;
        }

        if (!$min->getCurrency()->isEqualTo($max->getCurrency())) {
            throw new \InvalidArgumentException(\sprintf('The salary bounds must share one currency, got %s and %s.', $min->getCurrency(), $max->getCurrency()));
        }

        if ($min->isGreaterThan($max)) {
            throw new \InvalidArgumentException(\sprintf('The minimum salary %s is greater than the maximum %s.', $min, $max));
        }
    }
}
