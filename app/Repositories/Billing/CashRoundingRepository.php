<?php declare(strict_types=1);

namespace App\Repositories\Billing;

use App\Repositories\Shared\Cache\CacheLocator;
use Core\Domains\Billing\Kopecks;
use Core\Domains\Billing\Payment\CashRoundingRepositoryInterface;
use Core\Exceptions\ValidationException;
use Illuminate\Support\Facades\DB;

final class CashRoundingRepository implements CashRoundingRepositoryInterface
{
    public function apply(int $invoiceId, int $paymentId, int $actor, array $parts): void
    {
        $invoice = DB::table('invoices')->where('id', $invoiceId)->lockForUpdate()->first();
        if (!$invoice || $invoice->is_locked || $invoice->rounding_payment_id
            || DB::table('periods')->where('id', $invoice->period_id)->sharedLock()->value('is_closed')) {
            throw new ValidationException([], 'Округление счёта недоступно');
        }
        $base = Kopecks::from((float) $invoice->cost) - Kopecks::from((float) $invoice->rounding);
        $total = array_sum($parts);
        foreach ($parts as $id => $change) {
            $claim = DB::table('claims')->where('invoice_id', $invoiceId)->where('id', $id)->lockForUpdate()->first();
            if (!$claim || $claim->is_locked || (float) $claim->cash_rounding !== 0.0) {
                throw new ValidationException([], 'Начисление изменилось');
            }
            DB::table('claims')->where('id', $id)->update(['cash_rounding' => Kopecks::rubles($change)]);
            DB::table('billing_events')->insert([
                'event_key' => "cash_rounding:$paymentId:$id",
                'kind' => 'cash_rounding',
                'payment_id' => $paymentId,
                'account_id' => $invoice->account_id,
                'claim_id' => $id,
                'service_id' => $claim->original_service_id ?? $claim->service_id,
                'amount' => Kopecks::rubles($change),
                'actor_id' => $actor,
                'accounting_date' => now()->toDateString(),
                'analytics' => json_encode([
                    'invoice_id' => $invoiceId,
                    'base_cents' => $base,
                    'claim_cents' => Kopecks::from((float) $claim->cost),
                    'previous_rounding_cents' => Kopecks::from((float) $invoice->rounding),
                ], JSON_THROW_ON_ERROR),
            ]);
        }
        DB::table('invoices')->where('id', $invoiceId)->update([
            'cost' => Kopecks::rubles($base + $total),
            'rounding' => Kopecks::rubles($total),
            'rounding_payment_id' => $paymentId,
        ]);
        CacheLocator::LocalCache()->dropAll();
    }

    public function reverse(int $paymentId, int $actor, string $reason): void
    {
        $events = DB::table('billing_events')->where('payment_id', $paymentId)->where('kind', 'cash_rounding')->get();
        if ($events->isEmpty()) {
            return;
        }
        $invoice = DB::table('invoices')->where('rounding_payment_id', $paymentId)->lockForUpdate()->first();
        if (!$invoice || $invoice->is_locked
            || DB::table('periods')->where('id', $invoice->period_id)->sharedLock()->value('is_closed')) {
            throw new ValidationException([], 'Сторно округления недоступно');
        }
        $previous = json_decode($events->first()->analytics, true, flags: JSON_THROW_ON_ERROR)['previous_rounding_cents'];
        foreach ($events as $event) {
            $changed = DB::table('claims')->where('id', $event->claim_id)->where('invoice_id', $invoice->id)
                ->where('is_locked', false)->whereColumn('paid', '<=', 'cost')->where('cash_rounding', $event->amount)
                ->update(['cash_rounding' => 0]);
            if (!$changed) {
                throw new ValidationException([], 'Проверьте начисление и сторнируйте лишние списания');
            }
            DB::table('billing_events')->insert([
                'event_key' => 'rounding_reversal:' . $event->id,
                'kind' => 'rounding_reversal',
                'original_event_id' => $event->id,
                'payment_id' => $paymentId,
                'account_id' => $invoice->account_id,
                'claim_id' => $event->claim_id,
                'service_id' => $event->service_id,
                'amount' => -(float) $event->amount,
                'actor_id' => $actor,
                'reason' => $reason,
                'accounting_date' => now()->toDateString(),
                'analytics' => $event->analytics,
            ]);
        }
        DB::table('invoices')->where('id', $invoice->id)->update([
            'cost' => Kopecks::rubles(Kopecks::from((float) $invoice->cost) - Kopecks::from((float) $invoice->rounding) + $previous),
            'rounding' => Kopecks::rubles($previous),
            'rounding_payment_id' => null,
        ]);
        CacheLocator::LocalCache()->dropAll();
    }
}
