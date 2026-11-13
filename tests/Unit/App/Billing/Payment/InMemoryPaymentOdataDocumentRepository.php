<?php declare(strict_types=1);

namespace Tests\Unit\App\Billing\Payment;

use Carbon\Carbon;
use Core\Domains\Billing\Payment\PaymentExportStatusEnum;
use Core\Domains\Billing\Payment\PaymentOdataDocumentEntity;
use Core\Domains\Billing\Payment\PaymentOdataDocumentRepositoryInterface;

class InMemoryPaymentOdataDocumentRepository implements PaymentOdataDocumentRepositoryInterface
{
    /** @var array<int, PaymentOdataDocumentEntity> */
    public array $docs   = [];
    private int  $nextId = 1;

    public function add(PaymentOdataDocumentEntity $doc): PaymentOdataDocumentEntity
    {
        $this->save($doc);

        return $doc;
    }

    public function getPaymentIdsToSync(?Carbon $from = null): array
    {
        $ids = [];
        foreach ($this->docs as $doc) {
            $pending = $doc->getOdataStatus() !== PaymentExportStatusEnum::EXPORTED;
            $orphan  = $doc->getTransactionId() === null && $doc->getBasis() !== PaymentOdataDocumentEntity::BASIS_PROCEEDS;
            if ($pending || $orphan) {
                $ids[] = $doc->getPaymentId();
            }
        }

        return array_values(array_unique($ids));
    }

    public function save(PaymentOdataDocumentEntity $entity): void
    {
        if ( ! $entity->getId()) {
            $entity->setId($this->nextId++);
        }
        $this->nextId              = max($this->nextId, $entity->getId() + 1);
        $this->docs[$entity->getId()] = $entity;
    }

    public function delete(PaymentOdataDocumentEntity $entity): void
    {
        unset($this->docs[$entity->getId()]);
    }

    public function getByPaymentId(int $paymentId): array
    {
        return array_values(array_filter($this->docs, static fn($d) => $d->getPaymentId() === $paymentId));
    }

    public function getById(int $id): ?PaymentOdataDocumentEntity
    {
        return $this->docs[$id] ?? null;
    }

    public function getErrorCount(): int
    {
        return count(array_filter($this->docs, static fn($d) => $d->getOdataStatus() === PaymentExportStatusEnum::ERROR));
    }

    public function createForPayment(int $paymentId, string $basis, float $cost): PaymentOdataDocumentEntity
    {
        return $this->add(new PaymentOdataDocumentEntity()
            ->setPaymentId($paymentId)
            ->setBasis($basis)
            ->setCost($cost)
            ->setOdataStatus(PaymentExportStatusEnum::NONE));
    }

    public function createForTransaction(int $paymentId, int $transactionId, string $basis, float $cost): PaymentOdataDocumentEntity
    {
        return $this->createForPayment($paymentId, $basis, $cost)->setTransactionId($transactionId);
    }
}
