<?php declare(strict_types=1);

namespace App\Repositories\Billing;

use Core\Domains\Billing\Invoice\InvoiceTypeEnum;
use Core\Domains\Billing\Kopecks;
use Core\Domains\Billing\Payment\PaymentHistoryRepositoryInterface;
use Illuminate\Support\Facades\DB;

final class PaymentHistoryRepository implements PaymentHistoryRepositoryInterface
{
    public function get(int $paymentId, bool $includeTargets): array
    {
        return DB::transaction(function () use ($paymentId, $includeTargets): array {
            $payment = DB::table('payments')->find($paymentId);
            if (!$payment) {
                return [];
            }

            $data = json_decode($payment->data ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            $active = DB::table('billing_allocations')->where('payment_id', $paymentId)->whereNull('reversed_at');
            $allocated = Kopecks::from((float) $active->sum('amount'));
            $events = DB::table('billing_events as event')
                ->leftJoin('billing_allocations as allocation', 'allocation.id', '=', 'event.allocation_id')
                ->leftJoin('claims as claim', 'claim.id', '=', 'event.claim_id')
                ->leftJoin('invoices as invoice', 'invoice.id', '=', 'claim.invoice_id')
                ->leftJoin('periods as period', 'period.id', '=', 'invoice.period_id')
                ->leftJoin('services as service', 'service.id', '=', 'event.service_id')
                ->leftJoin('users as actor', 'actor.id', '=', 'event.actor_id')
                ->where('event.payment_id', $paymentId)->orderBy('event.id')
                ->get(['event.*', 'claim.name as claim_name', 'claim.invoice_id', 'service.name as service_name',
                    'allocation.reversed_at', 'claim.is_locked as claim_locked', 'invoice.is_locked as invoice_locked',
                    'period.is_closed', 'actor.last_name', 'actor.first_name', 'actor.middle_name']);
            $debited = 0;
            $previousRounding = null;
            $rows = [];
            foreach ($events as $event) {
                $analytics = json_decode($event->analytics ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                $amount = Kopecks::from((float) $event->amount);
                if (in_array($event->kind, ['refund', 'cancellation'], true)) {
                    $debited -= $amount;
                }
                if ($event->kind === 'cash_rounding') {
                    $previousRounding ??= $analytics['previous_rounding_cents'] ?? null;
                }
                $rows[] = [
                    'id' => $event->id,
                    'kind' => $event->kind,
                    'date' => $event->accounting_date,
                    'amount' => $amount,
                    'originalId' => $event->original_event_id,
                    'allocationId' => $event->allocation_id,
                    'claimId' => $event->claim_id,
                    'claim' => $analytics['display']['claim'] ?? $event->claim_name,
                    'invoiceId' => $analytics['display']['invoice_id'] ?? $analytics['invoice_id'] ?? $event->invoice_id,
                    'serviceId' => $event->service_id,
                    'service' => $analytics['display']['service'] ?? $event->service_name,
                    'actorId' => $event->actor_id,
                    'actor' => implode(' ', array_filter([$event->last_name, $event->first_name, $event->middle_name])) ?: null,
                    'reason' => $event->reason,
                    'group' => $event->group_id,
                    'reference' => $analytics['reference'] ?? null,
                    'canCorrect' => $includeTargets && in_array($event->kind, ['allocation', 'opening_allocation'], true)
                        && $event->invoice_id && $event->reversed_at === null
                        && !$event->claim_locked && !$event->invoice_locked && !$event->is_closed,
                ];
            }
            $cancelled = $events->contains('kind', 'cancellation');
            $replacement = $cancelled ? DB::table('payments')->where('source_key', 'reissue:' . $paymentId)->value('id') : null;
            $cost = Kopecks::from((float) $payment->cost);
            $verified = (bool) $payment->verified;
            $targets = $includeTargets && $verified && $payment->account_id && $allocated > 0
                ? $this->targets($payment->account_id)
                : [];

            return [
                'source' => $data['channel'] ?? null,
                'originalPaymentId' => $data['original_payment_id'] ?? null,
                'replacementId' => $replacement,
                'canReissue' => $includeTargets && $verified && !$payment->is_locked && $cancelled && !$replacement,
                'cost' => $cost,
                'allocated' => $allocated,
                'debited' => $debited,
                'free' => $verified ? $cost - $allocated - $debited : 0,
                'canDebit' => $includeTargets && $verified && !$payment->is_locked
                    && $payment->account_id && $debited < $cost,
                'events' => $rows,
                'targets' => $targets,
                'roundingCancellation' => $includeTargets && $debited === 0 && $previousRounding !== null
                    ? $this->roundingCancellation($paymentId, $previousRounding)
                    : null,
            ];
        });
    }

    private function roundingCancellation(int $paymentId, int $previousRounding): ?array
    {
        $invoice = DB::table('invoices')->where('rounding_payment_id', $paymentId)->first();
        if (!$invoice) {
            return null;
        }

        $rounding = Kopecks::from((float) $invoice->rounding);
        $costAfter = Kopecks::from((float) $invoice->cost) - $rounding + $previousRounding;

        return [
            'invoiceId' => $invoice->id,
            'rounding' => $rounding,
            'remaining' => max(0, $costAfter - Kopecks::from((float) $invoice->paid)),
        ];
    }

    private function targets(int $accountId): array
    {
        return DB::table('claims as claim')
            ->join('invoices as invoice', 'invoice.id', '=', 'claim.invoice_id')
            ->join('periods as period', 'period.id', '=', 'invoice.period_id')
            ->where('invoice.account_id', $accountId)
            ->where('invoice.type', '<>', InvoiceTypeEnum::OUTCOME->value)
            ->where('claim.is_locked', false)->where('invoice.is_locked', false)->where('period.is_closed', false)
            ->whereRaw('claim.cost + claim.cash_rounding > claim.paid')
            ->orderBy('invoice.id')->orderBy('claim.id')
            ->get(['claim.id', 'claim.invoice_id', 'claim.name', DB::raw('claim.cost + claim.cash_rounding - claim.paid as remaining')])
            ->map(static fn(object $claim): array => [
                'id' => $claim->id,
                'invoiceId' => $claim->invoice_id,
                'name' => $claim->name,
                'remaining' => Kopecks::from((float) $claim->remaining),
            ])->all();
    }
}
