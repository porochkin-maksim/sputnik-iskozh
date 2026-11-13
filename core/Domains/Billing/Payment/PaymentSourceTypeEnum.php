<?php declare(strict_types=1);

namespace Core\Domains\Billing\Payment;

use Core\Shared\Enums\EnumCommonTrait;

enum PaymentSourceTypeEnum: int
{
    use EnumCommonTrait;

    case PROCEEDS   = 1;
    case MEMBERSHIP = 2;
    case ELECTRIC   = 3;
    case TARGET     = 4;

    public function name(): string
    {
        return match ($this) {
            self::PROCEEDS   => 'Прочие поступления',
            self::MEMBERSHIP => 'Членские взносы',
            self::ELECTRIC   => 'Электроэнергия',
            self::TARGET     => 'Целевые мероприятия',
        };
    }

    public function isElectric(): bool
    {
        return $this === self::ELECTRIC;
    }
}
