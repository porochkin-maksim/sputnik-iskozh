<?php declare(strict_types=1);

namespace App\Repositories\Billing;

use App\Models\Billing\Allocation;
use App\Repositories\Shared\Cache\CacheLocator;
use App\Repositories\Shared\DB\RepositoryTrait;
use Core\Contracts\RepositoryDataMapperInterface;
use Core\Domains\Billing\Allocation\AllocationCollection;
use Core\Domains\Billing\Allocation\AllocationEntity;
use Core\Domains\Billing\Allocation\AllocationRepositoryInterface;
use Core\Domains\Billing\Allocation\AllocationSearcher;
use Core\Domains\Billing\Allocation\AllocationSearchResponse;
use Core\Repositories\RepositoryConfig;
use Core\Repositories\SearcherInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class AllocationEloquentRepository implements AllocationRepositoryInterface
{
    use RepositoryTrait;

    public function __construct(
        private readonly AllocationEloquentMapper $mapper,
    )
    {
    }

    protected function repositoryConfig(): RepositoryConfig
    {
        return new RepositoryConfig(
            modelClass         : Allocation::class,
            table              : Allocation::TABLE,
            collectionClass    : AllocationCollection::class,
            searchResponseClass: AllocationSearchResponse::class,
            searcherClass      : AllocationSearcher::class,
        );
    }

    protected function getMapper(): RepositoryDataMapperInterface
    {
        return $this->mapper;
    }

    public function search(SearcherInterface $searcher): AllocationSearchResponse
    {
        return $this->searchModels($searcher);
    }

    public function getById(?int $id): ?AllocationEntity
    {
        /** @var Allocation|null $model */
        $model = $this->getModelById($id);

        return $model ? $this->mapper->makeEntityFromRepositoryData($model) : null;
    }

    public function create(AllocationEntity $allocation): AllocationEntity
    {
        return $this->insertForClaim([$allocation]);
    }

    public function createForClaim(array $allocations): void
    {
        $this->insertForClaim($allocations);
    }

    /** @param non-empty-list<AllocationEntity> $allocations */
    private function insertForClaim(array $allocations): AllocationEntity
    {
        $first = $allocations[0] ?? throw new \LogicException('Не указаны списания');
        foreach ($allocations as $allocation) {
            if ($allocation->getId() !== null) {
                throw new \LogicException('Списание уже сохранено и не может быть изменено');
            }
            if ($allocation->getClaimId() !== $first->getClaimId()
                || $allocation->getAccountId() !== $first->getAccountId()
                || $allocation->getServiceId() !== $first->getServiceId()) {
                throw new \LogicException('Списания должны относиться к одному начислению и услуге');
            }
        }

        BillingLedger::assertReady();

        return DB::transaction(function () use ($first, $allocations): AllocationEntity {
            $claim = BillingWriteLock::claim($first->getClaimId(), accountId: $first->getAccountId());
            $analytics = BillingLedger::allocationAnalytics($claim, $first->getServiceId());
            foreach ($allocations as $allocation) {
                /** @var Allocation $model */
                $model = $this->mapper->makeRepositoryDataFromEntity($allocation, null);
                $model->save();
                BillingLedger::allocation($model, false, $allocation->getReason(), $allocation->getGroupId(), $analytics);
                $result ??= $this->mapper->makeEntityFromRepositoryData($model);
            }

            return $result;
        });
    }

    public function markReversed(AllocationEntity $allocation): AllocationEntity
    {
        if ($allocation->getId() === null || $allocation->getReversedAt() === null) {
            throw new \LogicException('Сторно возможно только для сохранённого и сторнированного списания');
        }

        BillingLedger::assertReady();
        DB::transaction(static function () use ($allocation): void {
            BillingWriteLock::claim($allocation->getClaimId(), accountId: $allocation->getAccountId());
            $updated = Allocation::query()
                ->where('claim_id', $allocation->getClaimId())
                ->where('account_id', $allocation->getAccountId())
                ->whereKey($allocation->getId())
                ->whereNull(Allocation::REVERSED_AT)
                ->update([
                    Allocation::REVERSED_AT => $allocation->getReversedAt(),
                    Allocation::REVERSED_BY => $allocation->getReversedBy(),
                ]);

            if ($updated === 0) {
                throw new \LogicException('Списание не найдено или уже сторнировано');
            }

            BillingLedger::reversal(
                $allocation->getId(),
                $allocation->getReversedBy(),
                $allocation->getReversedAt()->toDateString(),
                $allocation->getReason(),
                $allocation->getGroupId(),
            );
        });

        CacheLocator::LocalCache()->drop($this->cacheKey($allocation->getId()));

        return $this->getById($allocation->getId());
    }

    public function getActiveAllocatedSumByPaymentId(int $paymentId): float
    {
        BillingLedger::assertReady();

        return (float) Allocation::query()
            ->where(Allocation::PAYMENT_ID, $paymentId)
            ->whereNull(Allocation::REVERSED_AT)
            ->sum(Allocation::AMOUNT);
    }

    public function getActiveAllocatedSumByClaimId(int $claimId): float
    {
        BillingLedger::assertReady();

        return (float) Allocation::query()
            ->where(Allocation::CLAIM_ID, $claimId)
            ->whereNull(Allocation::REVERSED_AT)
            ->sum(Allocation::AMOUNT);
    }

    public function getActiveAllocatedSumsByAccountIds(array $accountIds): array
    {
        BillingLedger::assertReady();

        return Allocation::query()
            ->whereIn(Allocation::ACCOUNT_ID, $accountIds)
            ->whereNull(Allocation::REVERSED_AT)
            ->selectRaw('account_id, SUM(amount) AS total')
            ->groupBy('account_id')
            ->pluck('total', 'account_id')
            ->map(static fn($total) => (float) $total)
            ->all();
    }

    public function getActiveAllocatedSumByAccountId(int $accountId): float
    {
        BillingLedger::assertReady();

        return (float) Allocation::query()
            ->where(Allocation::ACCOUNT_ID, $accountId)
            ->whereNull(Allocation::REVERSED_AT)
            ->sum(Allocation::AMOUNT);
    }

    public function getActiveByClaimId(int $claimId): AllocationCollection
    {
        return $this->getActiveBy(Allocation::CLAIM_ID, $claimId);
    }

    public function getActiveByPaymentId(int $paymentId): AllocationCollection
    {
        return $this->getActiveBy(Allocation::PAYMENT_ID, $paymentId);
    }

    public function getActiveAllocatedSumsByPaymentIds(array $paymentIds): array
    {
        BillingLedger::assertReady();

        return Allocation::query()
            ->whereIn(Allocation::PAYMENT_ID, $paymentIds)
            ->whereNull(Allocation::REVERSED_AT)
            ->groupBy(Allocation::PAYMENT_ID)
            ->selectRaw(Allocation::PAYMENT_ID . ', SUM(' . Allocation::AMOUNT . ') as total')
            ->pluck('total', Allocation::PAYMENT_ID)
            ->map(static fn($total) => (float) $total)
            ->all();
    }

    private function getActiveBy(string $column, int $id): AllocationCollection
    {
        return $this->mapper->makeEntityFromRepositoryDatas(
            Allocation::query()
                ->where($column, $id)
                ->whereNull(Allocation::REVERSED_AT)
                ->orderBy(Allocation::ID)
                ->get(),
        );
    }

    public function hasActiveByPaymentId(int $paymentId): bool
    {
        return Allocation::query()
            ->where(Allocation::PAYMENT_ID, $paymentId)
            ->whereNull(Allocation::REVERSED_AT)
            ->exists();
    }

    public function hasActiveByClaimId(int $claimId): bool
    {
        return Allocation::query()
            ->where(Allocation::CLAIM_ID, $claimId)
            ->whereNull(Allocation::REVERSED_AT)
            ->exists();
    }
}
