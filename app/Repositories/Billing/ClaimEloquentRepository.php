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

    public function save(ClaimEntity $claim): ClaimEntity
    {
        /** @var Claim|null $model */
        $model = $this->getModelById($claim->getId());
        /** @var Claim $model */
        $model = $this->mapper->makeRepositoryDataFromEntity($claim, $model);
        $model->save();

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
