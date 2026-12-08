<?php

declare(strict_types=1);

namespace App\Shared\Kernel\Salary;

enum SalaryPeriod: string
{
    case Hour = 'hour';
    case Month = 'month';
    case Year = 'year';
}
