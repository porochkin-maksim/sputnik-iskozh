<?php declare(strict_types=1);

namespace Core\Domains\Billing\Payment;

use Carbon\Carbon;

class PaymentOdataDocumentEntity
{
    public const string BASIS_PROCEEDS = 'proceeds';

    private ?int    $id            = null;
    private ?int    $paymentId     = null;
    private ?int    $transactionId = null;
    private string  $direction     = 'incoming';
    private string  $basis;
    private ?string $odataRefKey   = null;
    private ?string $odataNumber   = null;
    private PaymentExportStatusEnum $odataStatus = PaymentExportStatusEnum::NONE;
    private ?string $odataError    = null;
    private float   $cost          = 0.0;
    private ?Carbon $exportedAt    = null;
    private ?int    $exportedBy    = null;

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

    public function getTransactionId(): ?int
    {
        return $this->transactionId;
    }

    public function setTransactionId(?int $transactionId): static
    {
        $this->transactionId = $transactionId;

        return $this;
    }

    public function getDirection(): string
    {
        return $this->direction;
    }

    public function setDirection(string $direction): static
    {
        $this->direction = $direction;

        return $this;
    }

    public function getBasis(): string
    {
        return $this->basis;
    }

    public function setBasis(string $basis): static
    {
        $this->basis = $basis;

        return $this;
    }

    public function getOdataRefKey(): ?string
    {
        return $this->odataRefKey;
    }

    public function setOdataRefKey(?string $odataRefKey): static
    {
        $this->odataRefKey = $odataRefKey;

        return $this;
    }

    public function getOdataNumber(): ?string
    {
        return $this->odataNumber;
    }

    public function setOdataNumber(?string $odataNumber): static
    {
        $this->odataNumber = $odataNumber;

        return $this;
    }

    public function getOdataStatus(): PaymentExportStatusEnum
    {
        return $this->odataStatus;
    }

    public function setOdataStatus(PaymentExportStatusEnum $odataStatus): static
    {
        $this->odataStatus = $odataStatus;

        return $this;
    }

    public function isPending(): bool
    {
        return $this->odataStatus === PaymentExportStatusEnum::NONE
            || $this->odataStatus === PaymentExportStatusEnum::ERROR;
    }

    public function getOdataError(): ?string
    {
        return $this->odataError;
    }

    public function setOdataError(?string $odataError): static
    {
        $this->odataError = $odataError;

        return $this;
    }

    public function getCost(): float
    {
        return $this->cost;
    }

    public function setCost(float $cost): static
    {
        $this->cost = $cost;

        return $this;
    }

    public function getExportedAt(): ?Carbon
    {
        return $this->exportedAt;
    }

    public function setExportedAt(mixed $exportedAt): static
    {
        $this->exportedAt = $exportedAt ? Carbon::parse($exportedAt) : null;

        return $this;
    }

    public function getExportedBy(): ?int
    {
        return $this->exportedBy;
    }

    public function setExportedBy(?int $exportedBy): static
    {
        $this->exportedBy = $exportedBy;

        return $this;
    }
}
