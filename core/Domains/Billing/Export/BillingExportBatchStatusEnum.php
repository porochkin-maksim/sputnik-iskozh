<?php declare(strict_types=1);

namespace Core\Domains\Billing\Export;

use Core\Shared\Enums\EnumCommonTrait;

enum BillingExportBatchStatusEnum: int
{
    use EnumCommonTrait;

    case NONE     = 0;
    case EXPORTED = 1;
    case ERROR    = 2;

    public function name(): string
    {
        return match ($this) {
            self::NONE     => 'Не выгружен',
            self::EXPORTED => 'Выгружен',
            self::ERROR    => 'Ошибка',
        };
    }
}
