<?php

declare(strict_types=1);

namespace App\Shared\Kernel\Salary;

use Brick\Money\Money;

final class InvalidSalaryRange extends \InvalidArgumentException
{
    public static function noBounds(): self
    {
        return new self('A salary range needs at least a minimum or a maximum.');
    }

    public static function notPositive(Money $amount): self
    {
        return new self(\sprintf('A salary bound must be greater than zero, got %s.', $amount));
    }

    public static function currencyMismatch(Money $min, Money $max): self
    {
        return new self(\sprintf(
            'Salary bounds must share one currency, got %s and %s.',
            $min->getCurrency()->getCurrencyCode(),
            $max->getCurrency()->getCurrencyCode(),
        ));
    }

    public static function minAboveMax(Money $min, Money $max): self
    {
        return new self(\sprintf('The salary minimum %s is above the maximum %s.', $min, $max));
    }
}
