<?php declare(strict_types=1);

namespace Core\Domains\Billing\Allocation;

use Core\Shared\Collections\Collection;
use Core\Shared\Collections\CollectionTrait;

/**
 * @template-extends Collection<int, AllocationEntity>
 */
class AllocationCollection extends Collection
{
    use CollectionTrait;

    public function getActive(): static
    {
        $result = new static();
        foreach ($this as $item) {
            if ( ! $item->isReversed()) {
                $result->add($item);
            }
        }

        return $result;
    }

    public function getTotalAmount(): float
    {
        $result = 0.0;
        foreach ($this as $item) {
            $result += (float) $item->getAmount();
        }

        return $result;
    }

    public function getActiveAmountByPaymentId(int $paymentId): float
    {
        $result = 0.0;
        foreach ($this as $item) {
            if ( ! $item->isReversed() && $item->getPaymentId() === $paymentId) {
                $result += (float) $item->getAmount();
            }
        }

        return $result;
    }

    public function getActiveAmountByClaimId(int $claimId): float
    {
        $result = 0.0;
        foreach ($this as $item) {
            if ( ! $item->isReversed() && $item->getClaimId() === $claimId) {
                $result += (float) $item->getAmount();
            }
        }

        return $result;
    }

    public function getActiveAmountByAccountId(int $accountId): float
    {
        $result = 0.0;
        foreach ($this as $item) {
            if ( ! $item->isReversed() && $item->getAccountId() === $accountId) {
                $result += (float) $item->getAmount();
            }
        }

        return $result;
    }
}