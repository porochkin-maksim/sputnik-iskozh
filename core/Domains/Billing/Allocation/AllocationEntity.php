<?php declare(strict_types=1);

namespace Core\Domains\Billing\Allocation;

use Carbon\Carbon;
use Core\Domains\Common\Traits\TimestampsTrait;
use Core\Exceptions\ValidationException;

class AllocationEntity
{
    use TimestampsTrait;

    private ?int                $id             = null;
    private ?int                $paymentId      = null;
    private ?int                $claimId        = null;
    private ?string             $claimName      = null;
    private ?int                $accountId      = null;
    private ?float              $amount         = null;
    private ?int                $serviceId      = null;
    private ?int                $createdBy      = null;
    private ?Carbon             $reversedAt     = null;
    private ?int                $reversedBy     = null;
    private ?int                $sourceTransactionId = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(?int $id): static
    {
        $this->id = $id;

        return $this;
    }

    public function getPaymentId(): ?int
    {
        return $this->paymentId;
    }

    public function setPaymentId(?int $paymentId): static
    {
        $this->paymentId = $paymentId;

        return $this;
    }

    public function getClaimId(): ?int
    {
        return $this->claimId;
    }

    public function setClaimId(?int $claimId): static
    {
        $this->claimId = $claimId;

        return $this;
    }

    public function getClaimName(): ?string
    {
        return $this->claimName;
    }

    public function setClaimName(?string $claimName): static
    {
        $this->claimName = $claimName;

        return $this;
    }

    public function getAccountId(): ?int
    {
        return $this->accountId;
    }

    public function setAccountId(?int $accountId): static
    {
        $this->accountId = $accountId;

        return $this;
    }

    public function getAmount(): ?float
    {
        return $this->amount;
    }

    public function setAmount(?float $amount): static
    {
        $this->amount = $amount;

        return $this;
    }

    /** Настоящая услуга начисления (у долга — исходная): по ней определяются тип и основание 1С. */
    public function getServiceId(): ?int
    {
        return $this->serviceId;
    }

    public function setServiceId(?int $serviceId): static
    {
        $this->serviceId = $serviceId;

        return $this;
    }

    public function getCreatedBy(): ?int
    {
        return $this->createdBy;
    }

    public function setCreatedBy(?int $createdBy): static
    {
        $this->createdBy = $createdBy;

        return $this;
    }

    public function getReversedAt(): ?Carbon
    {
        return $this->reversedAt;
    }

    public function setReversedAt(?Carbon $reversedAt): static
    {
        $this->reversedAt = $reversedAt;

        return $this;
    }

    public function getReversedBy(): ?int
    {
        return $this->reversedBy;
    }

    public function setReversedBy(?int $reversedBy): static
    {
        $this->reversedBy = $reversedBy;

        return $this;
    }

    public function getSourceTransactionId(): ?int
    {
        return $this->sourceTransactionId;
    }

    public function setSourceTransactionId(?int $sourceTransactionId): static
    {
        $this->sourceTransactionId = $sourceTransactionId;

        return $this;
    }

    private ?string $reason = null;
    private ?string $groupId = null;

    public function withCorrection(string $reason, string $groupId): static
    {
        $this->reason = $reason;
        $this->groupId = $groupId;

        return $this;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function getGroupId(): ?string
    {
        return $this->groupId;
    }

    public function isReversed(): bool
    {
        return $this->reversedAt !== null;
    }

    /**
     * @throws ValidationException
     */
    public function reverse(?int $userId, Carbon $at): static
    {
        if ($this->isReversed()) {
            throw new ValidationException([], 'Списание уже сторнировано');
        }

        $this->reversedAt = $at;
        $this->reversedBy = $userId;

        return $this;
    }
}