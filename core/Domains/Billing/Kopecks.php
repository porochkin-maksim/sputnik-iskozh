<?php declare(strict_types=1);

namespace Core\Domains\Billing;

use Core\Exceptions\ValidationException;

final class Kopecks
{
    // Граница точного представления копеек при обмене с существующими float-полями.
    public static function from(float $rubles): int
    {
        if (!is_finite($rubles) || abs($rubles) >= 10_000_000_000_000) {
            throw new ValidationException([], 'Сумма вне допустимого диапазона');
        }

        return (int) round($rubles * 100, 0, PHP_ROUND_HALF_UP);
    }

    public static function rubles(int $kopecks): float
    {
        if (abs($kopecks) >= 1_000_000_000_000_000) {
            throw new ValidationException([], 'Сумма вне допустимого диапазона');
        }

        return $kopecks / 100;
    }

    public static function round(float $rubles): float
    {
        return self::rubles(self::from($rubles));
    }
}
