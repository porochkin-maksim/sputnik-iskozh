<?php declare(strict_types=1);

namespace App\Repositories\Billing;

use App\Models\Billing\Allocation;
use Core\Contracts\RepositoryDataMapperInterface;
use Core\Domains\Billing\Allocation\AllocationCollection;
use Core\Domains\Billing\Allocation\AllocationEntity;
use Core\Shared\Collections\Collection;
use IteratorAggregate;

readonly class AllocationEloquentMapper implements RepositoryDataMapperInterface
{
    public function makeRepositoryDataFromEntity($entity, $data = null): object
    {
        return ($data ? : Allocation::make())->fill([
            Allocation::ACCOUNT_ID                => $entity->getAccountId(),
            Allocation::PAYMENT_ID                => $entity->getPaymentId(),
            Allocation::CLAIM_ID                  => $entity->getClaimId(),
            Allocation::CLAIM_NAME                => $entity->getClaimName(),
            Allocation::AMOUNT                    => $entity->getAmount(),
            Allocation::SERVICE_ID                => $entity->getServiceId(),
            Allocation::SOURCE_TRANSACTION_ID     => $entity->getSourceTransactionId(),
            Allocation::CREATED_BY                => $entity->getCreatedBy(),
            Allocation::CREATED_AT                => $entity->getCreatedAt() ?? ($entity->getSourceTransactionId() === null ? now() : null),
            Allocation::REVERSED_AT               => $entity->getReversedAt(),
            Allocation::REVERSED_BY               => $entity->getReversedBy(),
        ]);
    }

    public function makeEntityFromRepositoryData($data): object
    {
        /** @var Allocation $data */
        $result = (new AllocationEntity())
            ->setId($data->{Allocation::ID})
            ->setPaymentId($data->{Allocation::PAYMENT_ID})
            ->setClaimId($data->{Allocation::CLAIM_ID})
            ->setClaimName($data->{Allocation::CLAIM_NAME})
            ->setAccountId($data->{Allocation::ACCOUNT_ID})
            ->setAmount($data->{Allocation::AMOUNT})
            ->setServiceId($data->{Allocation::SERVICE_ID})
            ->setCreatedBy($data->{Allocation::CREATED_BY})
        ;

        if ($data->{Allocation::CREATED_AT} !== null) {
            $result->setCreatedAt($data->{Allocation::CREATED_AT});
        }

        if ($data->{Allocation::REVERSED_AT} !== null) {
            $result->setReversedAt($data->{Allocation::REVERSED_AT});
        }

        $result->setReversedBy($data->{Allocation::REVERSED_BY});
        $result->setSourceTransactionId($data->{Allocation::SOURCE_TRANSACTION_ID});

        return $result;
    }

    public function makeEntityFromRepositoryDatas(IteratorAggregate|array $datas): Collection
    {
        $result = new AllocationCollection();

        foreach ($datas as $data) {
            $result->add($this->makeEntityFromRepositoryData($data));
        }

        return $result;
    }
}
