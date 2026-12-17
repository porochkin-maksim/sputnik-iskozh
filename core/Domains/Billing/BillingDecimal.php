<?php declare(strict_types=1);

namespace Core\Domains\Billing;

use Core\Exceptions\ValidationException;

final class BillingDecimal
{
    public static function input(mixed $value, string $field, int $scale = 2): float
    {
        $text = is_string($value) ? str_replace(',', '.', trim($value)) : null;
        if ($text !== null && preg_match('/^\d+(?:\.\d{1,' . $scale . '})?$/D', $text)) {
            $number = (float) $text;
        }
        elseif (is_int($value) || is_float($value)) {
            $number = (float) $value;
        }
        else {
            $number = NAN;
        }

        if ( ! is_finite($number) || $number < 0 || $number >= 10_000_000_000_000
            || (float) sprintf('%.*F', $scale, $number) !== $number
            || ($text !== null && bccomp($text, sprintf('%.*F', $scale, $number), $scale) !== 0)) {
            $message = "Укажите неотрицательное число с точностью до $scale знаков после запятой";
            throw new ValidationException([$field => [$message]], $message);
        }

        return $number;
    }

    public static function cost(float $tariff, float $quantity): float
    {
        $price = sprintf('%.6F', self::input($tariff, 'tariff', 6));
        $units = sprintf('%.6F', self::input($quantity, 'quantity', 6));
        // Для округления до копеек достаточно третьего знака произведения.
        $product = bcmul($price, $units, 3);

        return self::input(bcadd($product, '0.005', 2), 'cost');
    }
}
