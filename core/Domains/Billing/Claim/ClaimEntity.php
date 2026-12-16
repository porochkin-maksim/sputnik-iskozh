<?php declare(strict_types=1);

namespace Core\Domains\Billing\Claim;

use Core\Domains\Billing\Kopecks;
use Core\Domains\Billing\Invoice\InvoiceEntity;
use Core\Domains\Billing\Service\ServiceEntity;
use Core\Domains\Common\Traits\TimestampsTrait;

class ClaimEntity
{
    use TimestampsTrait;

    private ?int           $id                = null;
    private ?int           $invoiceId         = null;
    private ?int           $serviceId         = null;
    private ?int           $originalServiceId = null;
    private ?int           $originalClaimId   = null;
    private ?string        $name              = null;
    private ?float         $tariff            = null;
    private ?float         $cost              = null;
    private ?float         $paid              = null;
    private ?float         $quantity          = null;
    private ?ServiceEntity $service           = null;
    private ?ServiceEntity $originalService   = null;
    private ?InvoiceEntity $invoice           = null;
    private ?bool          $isLocked          = false;

    private float $cashRounding = 0.0;

    public function setCashRounding(float $amount): static
    {
        $this->cashRounding = $amount;

        return $this;
    }

    public function getCashRounding(): float
    {
        return $this->cashRounding;
    }

    public function getPayable(): float
    {
        return Kopecks::round((float) $this->cost + $this->cashRounding);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(?int $id): static
    {
        $this->id = $id;

        return $this;
    }

    public function getInvoiceId(): ?int
    {
        return $this->invoiceId;
    }

    public function setInvoiceId(?int $invoiceId): static
    {
        $this->invoiceId = $invoiceId;

        return $this;
    }

    public function getServiceId(): ?int
    {
        return $this->serviceId;
    }

    public function setServiceId(?int $serviceId): static
    {
        $this->serviceId = $serviceId;

        return $this;
    }

    public function getOriginalServiceId(): ?int
    {
        return $this->originalServiceId;
    }

    public function setOriginalServiceId(?int $originalServiceId): static
    {
        $this->originalServiceId = $originalServiceId;

        return $this;
    }

    /**
     * Настоящая услуга начисления: у долга (услуга DEBT) — услуга исходного начисления.
     * Единственное место, где это определяется.
     */
    public function getEffectiveServiceId(): ?int
    {
        return $this->originalServiceId ?? $this->serviceId;
    }

    public function getOriginalClaimId(): ?int
    {
        return $this->originalClaimId;
    }

    public function setOriginalClaimId(?int $originalClaimId): static
    {
        $this->originalClaimId = $originalClaimId;

        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getTariff(): ?float
    {
        return $this->tariff;
    }

    public function setTariff(?float $tariff): static
    {
        $this->tariff = $tariff;

        return $this;
    }

    public function getCost(): ?float
    {
        return $this->cost;
    }

    public function setCost(?float $cost): static
    {
        $this->cost = $cost;

        return $this;
    }

    public function getPaid(): ?float
    {
        return $this->paid;
    }

    public function setPaid(?float $paid): static
    {
        $this->paid = $paid;

        return $this;
    }

    public function getQuantity(): ?float
    {
        return $this->quantity;
    }

    public function setQuantity(?float $quantity): static
    {
        $this->quantity = $quantity;

        return $this;
    }

    public function getDelta(): ?float
    {
        if ($this->getCost() === null || $this->getPaid() === null) {
            return null;
        }

        return Kopecks::rubles(Kopecks::from($this->getPayable()) - Kopecks::from($this->getPaid()));
    }

    public function getService(): ?ServiceEntity
    {
        return $this->service;
    }

    public function setService(?ServiceEntity $service): static
    {
        $this->service = $service;

        return $this;
    }

    public function getOriginalService(): ?ServiceEntity
    {
        return $this->originalService;
    }

    public function setOriginalService(?ServiceEntity $originalService): static
    {
        $this->originalService = $originalService;

        return $this;
    }

    public function getInvoice(): ?InvoiceEntity
    {
        return $this->invoice;
    }

    public function setInvoice(?InvoiceEntity $invoice): static
    {
        $this->invoice = $invoice;

        return $this;
    }

    public function getIsLocked(): ?bool
    {
        return $this->isLocked;
    }

    public function setIsLocked(?bool $isLocked): static
    {
        $this->isLocked = $isLocked;

        return $this;
    }

    public function isPaid(): bool
    {
        return $this->getPayable() === $this->getPaid();
    }

    public function isLocked(): bool
    {
        return ($this->isLocked ?? false) || ($this->invoice?->getPeriod()?->isClosed() ?? false);
    }
}
