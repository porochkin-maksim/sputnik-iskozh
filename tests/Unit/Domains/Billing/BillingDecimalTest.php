<?php declare(strict_types=1);

namespace Tests\Unit\Domains\Billing;

use Core\Domains\Billing\BillingDecimal;
use Core\Exceptions\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BillingDecimalTest extends TestCase
{
    public function test_rounds_only_the_product(): void
    {
        self::assertSame(1.01, BillingDecimal::cost(1.005, 1));
        self::assertSame(2.01, BillingDecimal::cost(1.005, 2));
        self::assertSame(0.0, BillingDecimal::cost(0.01, 0.499999));
        self::assertSame(0.01, BillingDecimal::cost(0.01, 0.5));
        self::assertSame(12.34, BillingDecimal::input('12,34', 'cost'));
        self::assertSame(0.000001, BillingDecimal::input('0.000001', 'quantity', 6));
    }

    public static function invalidAmounts(): array
    {
        return array_map(static fn($value) => [$value], [
            null, '', false, [], '10руб', '1e2', '1,001', 0.001, -1, INF, NAN, 10_000_000_000_000,
        ]);
    }

    #[DataProvider('invalidAmounts')]
    public function test_rejects_invalid_amounts(mixed $value): void
    {
        $this->expectException(ValidationException::class);
        BillingDecimal::input($value, 'cost');
    }
}
