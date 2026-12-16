<?php declare(strict_types=1);

namespace App\Repositories\Billing;

use App\Models\Billing\Acquiring;
use App\Repositories\Shared\DB\RepositoryTrait;
use Core\Contracts\RepositoryDataMapperInterface;
use Core\Domains\Billing\Acquiring\AcquiringCollection;
use Core\Domains\Billing\Acquiring\AcquiringEntity;
use Core\Domains\Billing\Acquiring\Contracts\AcquiringRepositoryInterface;
use Core\Domains\Billing\Acquiring\Models\AcquiringSearcher;
use Core\Domains\Billing\Acquiring\Models\AcquiringSearchResponse;
use Core\Repositories\RepositoryConfig;
use Core\Repositories\SearcherInterface;

class AcquiringEloquentRepository implements AcquiringRepositoryInterface
{
    use RepositoryTrait;

    public function __construct(
        private readonly AcquiringEloquentMapper $mapper,
    )
    {
    }

    protected function repositoryConfig(): RepositoryConfig
    {
        return new RepositoryConfig(
            modelClass         : Acquiring::class,
            table              : Acquiring::TABLE,
            collectionClass    : AcquiringCollection::class,
            searchResponseClass: AcquiringSearchResponse::class,
            searcherClass      : AcquiringSearcher::class,
        );
    }

    protected function getMapper(): RepositoryDataMapperInterface
    {
        return $this->mapper;
    }

    public function search(SearcherInterface $searcher): AcquiringSearchResponse
    {
        return $this->searchModels($searcher);
    }

    public function getById(?int $id): ?AcquiringEntity
    {
        /** @var Acquiring|null $model */
        $model = $this->getModelById($id);

        return $model ? $this->mapper->makeEntityFromRepositoryData($model) : null;
    }

    public function lockById(int $id): ?AcquiringEntity
    {
        $model = Acquiring::query()->lockForUpdate()->find($id);

        return $model ? $this->mapper->makeEntityFromRepositoryData($model) : null;
    }

    public function cancelPending(int $id): bool
    {
        return Acquiring::query()->whereKey($id)
            ->whereNull('payment_id')
            ->where('status', \Core\Domains\Billing\Acquiring\Enums\StatusEnum::PROCESS->value)
            ->update(['status' => \Core\Domains\Billing\Acquiring\Enums\StatusEnum::CANCELED->value]) === 1;
    }

    public function getByIds(array $ids): AcquiringSearchResponse
    {
        return $this->search($this->getEmptySearcher()->setIds($ids));
    }

    public function save(AcquiringEntity $acquiring): AcquiringEntity
    {
        /** @var Acquiring|null $model */
        $model = $acquiring->getId() ? Acquiring::query()->findOrFail($acquiring->getId()) : null;
        /** @var Acquiring $model */
        $model = $this->mapper->makeRepositoryDataFromEntity($acquiring, $model);
        $model->save();

        return $this->mapper->makeEntityFromRepositoryData($model);
    }
}
