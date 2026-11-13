<?php declare(strict_types=1);

namespace Core\Domains\Billing\Allocation;

use Core\Repositories\BaseSearcher;
use Core\Repositories\SearcherInterface;

class AllocationSearcher extends BaseSearcher
{
    public function setPaymentId(?int $id): static
    {
        if ($id === null) {
            $this->addWhere('payment_id', SearcherInterface::IS_NULL);
        } else {
            $this->addWhere('payment_id', SearcherInterface::EQUALS, $id);
        }

        return $this;
    }

    public function setClaimId(?int $id): static
    {
        if ($id === null) {
            $this->addWhere('claim_id', SearcherInterface::IS_NULL);
        } else {
            $this->addWhere('claim_id', SearcherInterface::EQUALS, $id);
        }

        return $this;
    }

    public function setAccountId(int $accountId): static
    {
        $this->addWhere('account_id', SearcherInterface::EQUALS, $accountId);

        return $this;
    }

    public function setActiveOnly(): static
    {
        $this->addWhere('reversed_at', SearcherInterface::IS_NULL);

        return $this;
    }

    public function setWithPayment(): static
    {
        $this->with[] = 'payment';

        return $this;
    }

    public function setWithClaim(): static
    {
        $this->with[] = 'claim';

        return $this;
    }
}