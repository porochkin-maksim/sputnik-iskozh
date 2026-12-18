<?php declare(strict_types=1);

namespace App\Repositories\Billing;

use App\Models\Billing\Allocation;
use App\Models\Billing\Claim;
use App\Models\Billing\Invoice;
use App\Repositories\Shared\Cache\CacheLocator;
use App\Repositories\Shared\DB\RepositoryTrait;
use Core\Contracts\RepositoryDataMapperInterface;
use Core\Domains\Billing\Claim\ClaimCollection;
use Core\Domains\Billing\Claim\ClaimEntity;
use Core\Domains\Billing\Claim\ClaimRepositoryInterface;
use Core\Domains\Billing\Claim\ClaimSearcher;
use Core\Domains\Billing\Claim\ClaimSearchResponse;
use Core\Exceptions\ValidationException;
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
            if ( ! Claim::query()->whereKey($id)->exists()) {
                return false;
            }
            $claim = BillingWriteLock::claim($id);
            if ((float) $claim->cash_rounding !== 0.0) {
                throw new ValidationException([], 'Сначала отмените округление кассового платежа');
            }
            Allocation::query()->where('claim_id', $id)->whereNotNull('reversed_at')
                ->update(['claim_id' => null]);

            $deleted = (bool) $claim->delete();
            CacheLocator::LocalCache()->dropAll();

            return $deleted;
        });
    }

    public function save(ClaimEntity $claim): ClaimEntity
    {
        return \Illuminate\Support\Facades\DB::transaction(fn() => $this->saveOpen($claim));
    }

    private function saveOpen(ClaimEntity $claim): ClaimEntity
    {
        /** @var Claim|null $model */
        $model = $claim->getId() ? BillingWriteLock::claim($claim->getId(), $claim->getInvoiceId()) : null;
        if ( ! $model) {
            BillingWriteLock::invoice($claim->getInvoiceId());
        }
        if ($model && ((float) $model->cash_rounding !== $claim->getCashRounding()
            || ($claim->getCashRounding() !== 0.0 && $claim->getPayable() < 0))) {
            throw new ValidationException([], 'Проверьте кассовое округление начисления');
        }
        /** @var Claim $model */
        $model = $this->mapper->makeRepositoryDataFromEntity($claim, $model);
        $model->save();
        CacheLocator::LocalCache()->dropAll();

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
