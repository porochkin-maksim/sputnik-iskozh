<?php declare(strict_types=1);

namespace App\Repositories\Billing;

use App\Models\Account\Account;
use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Repositories\Shared\Cache\CacheLocator;
use App\Repositories\Shared\DB\RepositoryTrait;
use Core\Contracts\RepositoryDataMapperInterface;
use Core\Domains\Billing\Invoice\InvoiceTypeEnum;
use Core\Domains\Billing\Kopecks;
use Core\Domains\Billing\Payment\PaymentCollection;
use Core\Domains\Billing\Payment\PaymentEntity;
use Core\Domains\Billing\Payment\PaymentRepositoryInterface;
use Core\Domains\Billing\Payment\PaymentSearcher;
use Core\Domains\Billing\Payment\PaymentSearchResponse;
use Core\Repositories\RepositoryConfig;
use Core\Repositories\SearcherInterface;
use Core\Exceptions\ValidationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class PaymentEloquentRepository implements PaymentRepositoryInterface
{
    use RepositoryTrait;

    public function __construct(
        private readonly PaymentEloquentMapper $mapper,
    )
    {
    }

    protected function repositoryConfig(): RepositoryConfig
    {
        return new RepositoryConfig(
            modelClass         : Payment::class,
            table              : Payment::TABLE,
            collectionClass    : PaymentCollection::class,
            searchResponseClass: PaymentSearchResponse::class,
            searcherClass      : PaymentSearcher::class,
        );
    }

    protected function getMapper(): RepositoryDataMapperInterface
    {
        return $this->mapper;
    }

    public function search(SearcherInterface $searcher): PaymentSearchResponse
    {
        return $this->searchModels($searcher);
    }

    public function getById(?int $id): ?PaymentEntity
    {
        /** @var Payment|null $model */
        $model = $this->getModelById($id);

        return $model ? $this->mapper->makeEntityFromRepositoryData($model) : null;
    }

    public function findBySourceKey(string $sourceKey): ?PaymentEntity
    {
        /** @var Payment|null $model */
        $model = Payment::query()->where('source_key', $sourceKey)->first();

        return $model ? $this->mapper->makeEntityFromRepositoryData($model) : null;
    }

    public function getByIds(array $ids): PaymentSearchResponse
    {
        return $this->search($this->getEmptySearcher()->setIds($ids));
    }

    public function getVerifiedNetTotals(array $accountIds): array
    {
        $payments = $this->getQuery(Payment::query())
            ->whereIn('payments.account_id', $accountIds)
            ->where('payments.verified', true);

        return DB::query()->fromSub($payments, 'verified_payments')
            ->selectRaw('account_id, SUM(ROUND(cost - debited, 2)) AS total')
            ->groupBy('account_id')
            ->pluck('total', 'account_id')
            ->map(static fn($total) => (float) $total)
            ->all();
    }

    public function save(PaymentEntity $payment): PaymentEntity
    {
        return DB::transaction(function () use ($payment): PaymentEntity {
            $ids = array_filter([$payment->getAccountId(), $payment->getId()
                ? Payment::query()->whereKey($payment->getId())->value('account_id') : null]);
            Account::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            $model = $payment->getId() ? Payment::query()->lockForUpdate()->findOrFail($payment->getId()) : null;
            if ($model?->is_locked || ($model?->account_id && !in_array($model->account_id, $ids))) {
                throw new ValidationException([], 'Платёж заблокирован или был изменён');
            }
            $confirmed = $model?->verified ?? false;
            $source = $payment->getData()['source_key'] ?? null;
            if ( ! $model && ($payment->getData()['import'] ?? false)) {
                BillingWriteLock::invoice($payment->getInvoiceId(), $payment->getAccountId());
            }
            if (!$model && $source) {
                $acquiringId = $payment->getData()['acquiring_id'] ?? null;
                $matched = DB::table('billing_events')->where('event_key', 'match:' . $source)->first();
                if ($matched || $acquiringId !== null) {
                    $paymentId = $acquiringId !== null
                        ? DB::table('acquiring')->where('id', $acquiringId)->where('status', \Core\Domains\Billing\Acquiring\Enums\StatusEnum::PAID->value)->value('payment_id')
                        : $matched->payment_id;
                    $linked = $paymentId ? Payment::query()->lockForUpdate()->find($paymentId) : null;
                    if (!$linked?->verified || $linked->account_id !== $payment->getAccountId()
                        || $linked->cost !== $payment->getCost() || $linked->invoice_id !== $payment->getInvoiceId()
                        || ($matched && $matched->payment_id !== $linked->id)
                        || Payment::query()->where('source_key', $source)->exists()) {
                        throw new ValidationException([], 'Требуется ручная сверка эквайринга с выпиской');
                    }
                    if (!$matched) {
                        BillingLedger::assertReady();
                        if (DB::table('billing_events')->where('payment_id', $linked->id)->where('kind', 'bank_match')->exists()) {
                            throw new ValidationException([], 'Эквайринг уже сопоставлен с другой операцией');
                        }
                        DB::table('billing_events')->insert([
                            'event_key' => 'match:' . $source,
                            'kind' => 'bank_match',
                            'account_id' => $linked->account_id,
                            'payment_id' => $linked->id,
                            'amount' => 0,
                            'accounting_date' => $payment->getPaidAt()->toDateString(),
                            'analytics' => json_encode(['acquiring_id' => $acquiringId], JSON_THROW_ON_ERROR),
                        ]);
                    }

                    return $this->mapper->makeEntityFromRepositoryData($linked);
                }
                $existing = Payment::query()->where('source_key', $source)->lockForUpdate()->first();
                if ($existing) {
                    if ($existing->account_id !== $payment->getAccountId() || $existing->cost !== $payment->getCost()
                        || $existing->invoice_id !== $payment->getInvoiceId()
                        || $existing->paid_at?->toDateString() !== $payment->getPaidAt()?->toDateString()) {
                        throw new ValidationException([], 'Операция с таким ключом уже проведена с другими реквизитами');
                    }

                    return $this->mapper->makeEntityFromRepositoryData($existing);
                }
            }
            if ($confirmed) {
                if (!$payment->isVerified() || $model->account_id !== $payment->getAccountId()
                    || $model->cost !== $payment->getCost() || $model->invoice_id !== $payment->getInvoiceId()
                    || $model->paid_at?->toDateString() !== $payment->getPaidAt()?->toDateString()
                    || $model->source_key !== $source) {
                    throw new ValidationException([], 'Нельзя изменить подтверждённое поступление');
                }
                $model->comment = $payment->getComment();
            } else {
                $model = $this->mapper->makeRepositoryDataFromEntity($payment, $model);
                $model->source_key = $source;
            }
            if ($model->verified && !$confirmed) {
                BillingLedger::assertReady();
                if ($model->invoice_id) {
                    $invoice = \App\Models\Billing\Invoice::query()->lockForUpdate()->find($model->invoice_id);
                    if (!$invoice || $invoice->account_id !== $model->account_id || ($invoice->is_locked && ($payment->getData()['import'] ?? false))) {
                        throw new ValidationException([], 'Проверьте принадлежность и доступность счёта');
                    }
                }
                if (!$model->account_id || $model->cost <= 0 || !$model->paid_at || Kopecks::round($model->cost) !== $model->cost) {
                    throw new ValidationException([], 'Не заполнены реквизиты поступления');
                }
            }
            $model->save();
            if ($model->verified && !$confirmed) {
                BillingLedger::receipt($model);
                \App\Repositories\Shared\Cache\CacheLocator::LocalCache()->dropAll();
            }

            return $this->mapper->makeEntityFromRepositoryData($model);
        });
    }

    public function recordDebit(int $paymentId, string $kind, float $amount, string $reference, string $reason, int $userId): void
    {
        BillingLedger::assertReady();
        $receipt = DB::table('billing_events')->where('event_key', 'receipt:' . $paymentId)->lockForUpdate()->first();
        if (!$receipt) {
            throw new ValidationException([], 'Не найдено исходное поступление');
        }
        if ($kind === 'cancellation') {
            $invoiceId = Payment::query()->whereKey($paymentId)->value('invoice_id');
            if ($invoiceId) {
                BillingWriteLock::invoice($invoiceId, $receipt->account_id);
            }
        }
        $key = $kind . ':' . hash('sha256', $reference);
        if (DB::table('billing_events')->where('event_key', $key)->lockForUpdate()->exists()) {
            throw new ValidationException([], 'Документ корректировки уже зарегистрирован');
        }
        DB::table('billing_events')->insert([
            'event_key' => $key,
            'kind' => $kind,
            'amount' => -$amount,
            'original_event_id' => $receipt->id,
            'payment_id' => $paymentId,
            'account_id' => $receipt->account_id,
            'accounting_date' => now()->toDateString(),
            'actor_id' => $userId,
            'reason' => $reason,
            'analytics' => json_encode(['reference' => $reference, 'receipt' => json_decode($receipt->analytics, true)], JSON_THROW_ON_ERROR),
        ]);
        \App\Repositories\Shared\Cache\CacheLocator::LocalCache()->dropAll();
    }

    public function reissue(int $id, int $invoiceId, string $number, string $reason, int $actor, ?int $expectedFree = null, ?int $expectedCost = null): int
    {
        return DB::transaction(static function () use ($id, $invoiceId, $number, $reason, $actor, $expectedFree, $expectedCost): int {
            $accounts = Account::query()
                ->where('id', Payment::query()->select('account_id')->whereKey($id))
                ->orWhere('id', Invoice::query()->select('account_id')->whereKey($invoiceId))
                ->orderBy('id')->lockForUpdate()->get();
            BillingLedger::assertReady();
            $from = Payment::query()->whereKey($id)->value('account_id');
            $to = Invoice::query()->whereKey($invoiceId)->value('account_id');
            if ($from === $to || !$accounts->find($from) || $accounts->find($to)?->number !== $number) {
                throw new ValidationException([], 'Проверьте номер другого участка и принадлежность счёта');
            }
            $original = Payment::query()->lockForUpdate()->find($id);
            $key = 'reissue:' . $id;
            if (!$original?->verified || $original->is_locked || $original->account_id !== $from
                || Payment::query()->where('source_key', $key)->lockForUpdate()->exists()
                || !DB::table('billing_events')->where('payment_id', $id)->where('kind', 'cancellation')
                    ->where('amount', -$original->cost)->lockForUpdate()->exists()) {
                throw new ValidationException([], 'Требуется полностью отменённое поступление без замены');
            }
            if ($original->invoice_id) {
                BillingWriteLock::invoice($original->invoice_id, $from);
            }
            if ($expectedCost !== null && $expectedCost !== Kopecks::from((float) $original->cost)) {
                throw new ValidationException([], 'Стоимость поступления изменилась. Обновите предварительный расчёт');
            }
            if ($expectedFree !== null) {
                $allocated = DB::table('billing_allocations')->where('payment_id', $id)->whereNull('reversed_at')->sum('amount');
                $debits = DB::table('billing_events')->where('payment_id', $id)->whereIn('kind', ['refund', 'cancellation'])->sum('amount');
                $free = Kopecks::from((float) $original->cost)
                    - Kopecks::from((float) $allocated)
                    + Kopecks::from((float) $debits);
                if ($expectedFree !== $free) {
                    throw new ValidationException([], 'Данные поступления изменились. Обновите предварительный расчёт');
                }
            }
            $invoice = BillingWriteLock::invoice($invoiceId, $to);
            if ((int) $invoice->type === InvoiceTypeEnum::OUTCOME->value) {
                throw new ValidationException([], 'Выберите счёт для поступления');
            }
            $payment = Payment::make([
                'invoice_id' => $invoiceId,
                'account_id' => $to,
                'cost' => $original->getRawOriginal('cost'),
                'verified' => true,
                'moderated' => true,
                'paid_at' => now()->toDateString(),
                'name' => 'Исправление поступления №' . $id,
                'data' => [
                    'channel' => 'reissue', 'actor_id' => $actor, 'original_payment_id' => $id, 'source_key' => $key,
                ],
            ]);
            $payment->source_key = $key;
            $payment->save();
            BillingLedger::receipt($payment, reason: $reason);
            CacheLocator::LocalCache()->dropAll();

            return $to;
        });
    }

    public function deleteById(?int $id): bool
    {
        return DB::transaction(static function () use ($id): bool {
            $account = Payment::query()->whereKey($id)->value('account_id');
            Account::query()->whereKey($account)->lockForUpdate()->first();
            $model = Payment::query()->lockForUpdate()->find($id);
            if (!$model) {
                return false;
            }
            if ($model->verified || $model->is_locked || $model->account_id !== $account
                || DB::table('payment_odata_documents')->where('payment_id', $id)->lockForUpdate()->first()
                || DB::table('billing_allocations')->where('payment_id', $id)->lockForUpdate()->first()) {
                throw new ValidationException([], 'Платёж нельзя удалить');
            }

            return (bool) $model->delete();
        });
    }

    protected function getQuery(Builder $query): Builder
    {
        return $query->select(Payment::TABLE . '.*')
            ->selectSub(DB::table('billing_events')->selectRaw('COALESCE(-SUM(amount),0)')
                ->whereColumn('payment_id', 'payments.id')->whereIn('kind', ['refund', 'cancellation']), 'debited')
            ->leftJoin(Account::TABLE, Account::TABLE . '.' . Account::ID, SearcherInterface::EQUALS, Payment::TABLE . '.' . Payment::ACCOUNT_ID)
            ->selectSub(Account::TABLE . '.' . Account::NUMBER, 'account_number');
    }
}
