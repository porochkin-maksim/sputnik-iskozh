<?php declare(strict_types=1);

namespace App\Repositories\Billing;

use App\Models\Billing\Allocation;
use App\Models\Billing\Claim;
use App\Models\Billing\Payment;
use App\Models\Billing\Service;
use Core\Exceptions\ValidationException;
use Illuminate\Support\Facades\DB;

final class BillingLedger
{
    private static function snapshot(): array
    {
        return (new \App\Services\OData\ODataConfigService())->snapshot();
    }

    public static function assertReady(): void
    {
        if (DB::table('billing_state')->where('id', 1)->value('activated_at') === null) {
            throw new ValidationException([], 'Баланс недоступен до завершения переноса и сверки списаний');
        }
    }

    public static function receipt(Payment $payment, bool $opening = false, ?string $reason = null): void
    {
        DB::table('billing_events')->insert([
            'event_key' => 'receipt:' . $payment->id,
            'kind' => $opening ? 'opening_receipt' : 'receipt',
            'reason' => $reason,
            'payment_id' => $payment->id,
            'account_id' => $payment->account_id,
            'amount' => $payment->getRawOriginal('cost'),
            'accounting_date' => $payment->paid_at?->toDateString(),
            'actor_id' => $opening ? null : ($payment->data['actor_id'] ?? null),
            'analytics' => json_encode(self::snapshot() + [
                'source' => $payment->source_key,
                'channel' => $payment->data['channel'] ?? null,
                'invoice_id' => $payment->invoice_id,
            ], JSON_THROW_ON_ERROR),
        ]);
    }

    public static function allocationAnalytics(?Claim $claim, int $serviceId): string
    {
        $service = Service::query()->find($serviceId);

        return json_encode(self::snapshot() + ($service?->only(['type', 'odata_operation', 'odata_basis_key',
            'odata_contract_key', 'odata_article_key']) ?? []) + [
            'display' => [
                'invoice_id' => $claim?->invoice_id,
                'claim'      => $claim?->name,
                'service'    => $service?->name,
            ],
        ], JSON_THROW_ON_ERROR);
    }

    public static function allocation(
        Allocation $row,
        bool $opening = false,
        ?string $reason = null,
        ?string $group = null,
        ?string $analytics = null,
    ): void
    {
        DB::table('billing_events')->insert([
            'event_key' => 'allocation:' . $row->id,
            'kind' => $opening ? 'opening_allocation' : 'allocation',
            'payment_id' => $row->payment_id,
            'account_id' => $row->account_id,
            'allocation_id' => $row->id,
            'claim_id' => $row->claim_id,
            'service_id' => $row->service_id,
            'amount' => $row->getRawOriginal('amount'),
            'actor_id' => $row->created_by,
            'reason' => $reason,
            'group_id' => $group,
            'accounting_date' => $row->created_at?->toDateString(),
            'analytics' => $analytics ?? self::allocationAnalytics(Claim::query()->find($row->claim_id), $row->service_id),
        ]);
    }

    public static function reversal(int $id, ?int $userId, string $date, ?string $reason, ?string $group): void
    {
        $original = DB::table('billing_events')->where('event_key', 'allocation:' . $id)->first();
        if (!$original) {
            throw new ValidationException([], 'Не найдено исходное событие списания');
        }
        DB::table('billing_events')->insert([
            'event_key' => 'reversal:' . $id,
            'kind' => 'reversal',
            'original_event_id' => $original->id,
            'account_id' => $original->account_id,
            'payment_id' => $original->payment_id,
            'claim_id' => $original->claim_id,
            'service_id' => $original->service_id,
            'allocation_id' => $id,
            'amount' => '-' . $original->amount,
            'actor_id' => $userId,
            'reason' => $reason ?? ($userId ? 'Ручное сторно' : 'Системное сторно'),
            'group_id' => $group,
            'accounting_date' => $date,
            'analytics' => $original->analytics,
        ]);
    }
}
