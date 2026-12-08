<?php

declare(strict_types=1);

namespace App\Ingestion\Domain;

final class InvalidSalaryRange extends \InvalidArgumentException
{
    public static function noBounds(): self
    {
        return new self('A salary range needs at least a minimum or a maximum.');
    }

    public static function negativeAmount(string $amount): self
    {
        return new self(\sprintf('A salary amount cannot be negative, got %s.', $amount));
    }

    public static function currencyMismatch(string $minCurrency, string $maxCurrency): self
    {
        return new self(\sprintf(
            'The minimum and the maximum must share a currency, got %s and %s.',
            $minCurrency,
            $maxCurrency,
        ));
    }

    public static function minGreaterThanMax(string $min, string $max): self
    {
        return new self(\sprintf('The minimum %s is greater than the maximum %s.', $min, $max));
    }
}
