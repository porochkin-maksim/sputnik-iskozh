<?php declare(strict_types=1);

namespace App\Repositories\Billing;

use App\Models\Billing\Claim;
use App\Models\Billing\Invoice;
use App\Repositories\Shared\DB\RepositoryTrait;
use Core\Contracts\RepositoryDataMapperInterface;
use Core\Domains\Billing\Claim\ClaimCollection;
use Core\Domains\Billing\Claim\ClaimEntity;
use Core\Domains\Billing\Claim\ClaimRepositoryInterface;
use Core\Domains\Billing\Claim\ClaimSearcher;
use Core\Domains\Billing\Claim\ClaimSearchResponse;
use Core\Repositories\RepositoryConfig;
use Core\Repositories\SearcherInterface;
use Illuminate\Database\Eloquent\Builder;

class ClaimEloquentRepository implements ClaimRepositoryInterface
{
    use RepositoryTrait;

    public function __construct(
        private readonly ClaimEloquentMapper $mapper,
    )
    {
    }

    protected function repositoryConfig(): RepositoryConfig
    {
        return new RepositoryConfig(
            modelClass         : Claim::class,
            table              : Claim::TABLE,
            collectionClass    : ClaimCollection::class,
            searchResponseClass: ClaimSearchResponse::class,
            searcherClass      : ClaimSearcher::class,
        );
    }

    protected function getMapper(): RepositoryDataMapperInterface
    {
        return $this->mapper;
    }

    public function search(SearcherInterface $searcher): ClaimSearchResponse
    {
        return $this->searchModels($searcher);
    }

    public function getById(?int $id): ?ClaimEntity
    {
        /** @var Claim|null $model */
        $model = $this->getModelById($id);

        return $model ? $this->mapper->makeEntityFromRepositoryData($model) : null;
    }

    public function getByIds(array $ids): ClaimSearchResponse
    {
        return $this->search($this->getEmptySearcher()->setIds($ids));
    }

    public function deleteById(?int $id): bool
    {
        return \Illuminate\Support\Facades\DB::transaction(static function () use ($id): bool {
            $claim = Claim::query()->lockForUpdate()->find($id);
            if (!$claim) {
                return false;
            }
            self::assertOpen($claim->invoice_id, $claim);
            if ((float) $claim->cash_rounding !== 0.0) {
                throw new \Core\Exceptions\ValidationException([], 'Сначала отмените округление кассового платежа');
            }
            \App\Models\Billing\Allocation::query()->where('claim_id', $id)->whereNotNull('reversed_at')
                ->update(['claim_id' => null]);

            return (bool) $claim->delete();
        });
    }

    private static function assertOpen(int $invoiceId, ?Claim $claim): void
    {
        $invoice = Invoice::query()->lockForUpdate()->find($invoiceId);
        if (!$invoice || $invoice->is_locked || $claim?->is_locked || ($claim && $claim->invoice_id !== $invoiceId)) {
            throw new \Core\Exceptions\ValidationException([], 'Изменение закрытого начисления или перенос между счетами запрещены');
        }
    }

    public function save(ClaimEntity $claim): ClaimEntity
    {
        return \Illuminate\Support\Facades\DB::transaction(fn() => $this->saveOpen($claim));
    }

    private function saveOpen(ClaimEntity $claim): ClaimEntity
    {
        /** @var Claim|null $model */
        $model = $claim->getId() ? Claim::query()->lockForUpdate()->findOrFail($claim->getId()) : null;
        self::assertOpen($claim->getInvoiceId(), $model);
        if ($model && ((float) $model->cash_rounding !== $claim->getCashRounding()
            || ($claim->getCashRounding() !== 0.0 && $claim->getPayable() < 0))) {
            throw new \Core\Exceptions\ValidationException([], 'Проверьте кассовое округление начисления');
        }
        /** @var Claim $model */
        $model = $this->mapper->makeRepositoryDataFromEntity($claim, $model);
        $model->save();
        \App\Repositories\Shared\Cache\CacheLocator::LocalCache()->dropAll();

        return $this->mapper->makeEntityFromRepositoryData($model);
    }

    protected function getQuery(Builder $query): Builder
    {
        return $query->select(Claim::TABLE . '.*');
    }

    public function lockByPeriodId(int $periodId): void
    {
        Claim::query()
            ->where(Claim::IS_LOCKED, false)
            ->whereHas(Claim::RELATION_INVOICE, static fn(Builder $query) => $query->where(Invoice::PERIOD_ID, $periodId))
            ->update([Claim::IS_LOCKED => true]);
    }

    public function getPaidSumByInvoiceId(int $invoiceId): float
    {
        return (float) Claim::query()
            ->where(Claim::INVOICE_ID, $invoiceId)
            ->sum(Claim::PAID);
    }
}
