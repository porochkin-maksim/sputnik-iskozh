<?php declare(strict_types=1);

namespace App\Repositories\Billing;

use App\Models\Account\Account;
use App\Models\Billing\Claim;
use App\Models\Billing\Invoice;
use App\Models\Billing\Period;
use Core\Exceptions\ValidationException;

/** Вызывать внутри транзакции. Закрытие года также начинает с лицевых счетов. */
final class BillingWriteLock
{
    public static function period(int $accountId, int $periodId): void
    {
        if ( ! Account::query()->whereKey($accountId)->lockForUpdate()->first()
            || ! Period::query()->whereKey($periodId)->where('is_closed', false)->sharedLock()->first()) {
            throw new ValidationException([], 'Лицевой счёт не найден или период недоступен');
        }
    }

    public static function invoice(int $id, ?int $accountId = null): Invoice
    {
        $owner = Invoice::query()->find($id);
        if ( ! $owner || ($accountId !== null && $owner->account_id !== $accountId)) {
            throw new ValidationException([], 'Счёт не найден или принадлежит другому участку');
        }

        self::period($owner->account_id, $owner->period_id);
        $invoice = Invoice::query()->lockForUpdate()->find($id);
        if ( ! $invoice || $invoice->is_locked || $invoice->account_id !== $owner->account_id
            || $invoice->period_id !== $owner->period_id) {
            throw new ValidationException([], 'Счёт заблокирован или был изменён');
        }

        return $invoice;
    }

    public static function claim(int $id, ?int $invoiceId = null, ?int $accountId = null): Claim
    {
        $invoiceId ??= Claim::query()->whereKey($id)->value('invoice_id');
        if ( ! $invoiceId) {
            throw new ValidationException([], 'Начисление не найдено');
        }
        self::invoice($invoiceId, $accountId);
        $claim = Claim::query()->lockForUpdate()->find($id);
        if ( ! $claim || $claim->is_locked || $claim->invoice_id !== $invoiceId) {
            throw new ValidationException([], 'Начисление заблокировано или принадлежит другому счёту');
        }

        return $claim;
    }
}
