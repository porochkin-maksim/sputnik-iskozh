<?php declare(strict_types=1);

namespace App\Repositories\Billing;

use App\Models\Billing\Payment;
use App\Models\Billing\PaymentOdataDocument as PaymentOdataDocumentModel;
use Carbon\Carbon;
use Core\Domains\Billing\Payment\PaymentExportStatusEnum;
use Core\Domains\Billing\Payment\PaymentOdataDocumentEntity;
use Core\Domains\Billing\Payment\PaymentOdataDocumentRepositoryInterface;

readonly class OdataDocumentEloquentRepository implements PaymentOdataDocumentRepositoryInterface
{
    public function getPaymentIdsToSync(?Carbon $from = null): array
    {
        $query = PaymentOdataDocumentModel::query()
            ->whereNotNull('payment_id')
            ->where(static function ($q): void {
                $q->where('odata_status', '!=', PaymentExportStatusEnum::EXPORTED->value)
                    ->orWhere(static fn($orphan) => $orphan
                        ->whereNull('transaction_id')
                        ->where('basis', '!=', PaymentOdataDocumentEntity::BASIS_PROCEEDS));
            });

        if ($from !== null) {
            $query->whereHas('payment', static fn($sub) => $sub->where(Payment::PAID_AT, '>=', $from));
        }

        return $query
            ->distinct()
            ->pluck('payment_id')
            ->map(static fn($id) => (int) $id)
            ->all();
    }

    public function save(PaymentOdataDocumentEntity $entity): void
    {
        $model = $entity->getId()
            ? PaymentOdataDocumentModel::find($entity->getId())
            : new PaymentOdataDocumentModel();

        if ( ! $model) {
            $model = new PaymentOdataDocumentModel();
        }

        $model->payment_id     = $entity->getPaymentId();
        $model->transaction_id = $entity->getTransactionId();
        $model->direction      = $entity->getDirection();
        $model->basis          = $entity->getBasis();
        $model->odata_ref_key  = $entity->getOdataRefKey();
        $model->odata_number   = $entity->getOdataNumber();
        $model->odata_status   = $entity->getOdataStatus()->value;
        $model->odata_error    = $entity->getOdataError();
        $model->cost           = $entity->getCost();
        $model->exported_at    = $entity->getExportedAt();
        $model->exported_by    = $entity->getExportedBy();

        $model->save();

        if ( ! $entity->getId()) {
            $entity->setId($model->id);
        }
    }

    public function delete(PaymentOdataDocumentEntity $entity): void
    {
        PaymentOdataDocumentModel::whereKey($entity->getId())->delete();
    }

    public function getById(int $id): ?PaymentOdataDocumentEntity
    {
        $model = PaymentOdataDocumentModel::find($id);

        return $model ? $this->toEntity($model) : null;
    }

    public function getErrorCount(): int
    {
        return PaymentOdataDocumentModel::where('odata_status', PaymentExportStatusEnum::ERROR->value)->count();
    }

    public function getByPaymentId(int $paymentId): array
    {
        return PaymentOdataDocumentModel::where('payment_id', $paymentId)
            ->get()
            ->map(fn(PaymentOdataDocumentModel $m) => $this->toEntity($m))
            ->all();
    }

    public function createForPayment(int $paymentId, string $basis, float $cost): PaymentOdataDocumentEntity
    {
        $entity = new PaymentOdataDocumentEntity();
        $entity->setPaymentId($paymentId);
        $entity->setDirection('incoming');
        $entity->setBasis($basis);
        $entity->setCost($cost);
        $entity->setOdataStatus(PaymentExportStatusEnum::NONE);

        $this->save($entity);

        return $entity;
    }

    public function createForTransaction(int $paymentId, int $transactionId, string $basis, float $cost): PaymentOdataDocumentEntity
    {
        $entity = new PaymentOdataDocumentEntity();
        $entity->setPaymentId($paymentId);
        $entity->setTransactionId($transactionId);
        $entity->setDirection('incoming');
        $entity->setBasis($basis);
        $entity->setCost($cost);
        $entity->setOdataStatus(PaymentExportStatusEnum::NONE);

        $this->save($entity);

        return $entity;
    }

    private function toEntity(PaymentOdataDocumentModel $model): PaymentOdataDocumentEntity
    {
        return new PaymentOdataDocumentEntity()
            ->setId($model->id)
            ->setPaymentId($model->payment_id)
            ->setTransactionId($model->transaction_id)
            ->setDirection($model->direction)
            ->setBasis($model->basis)
            ->setOdataRefKey($model->odata_ref_key)
            ->setOdataNumber($model->odata_number)
            ->setOdataStatus(PaymentExportStatusEnum::tryFrom($model->odata_status ?? PaymentExportStatusEnum::NONE->value) ?? PaymentExportStatusEnum::NONE)
            ->setOdataError($model->odata_error)
            ->setCost((float) ($model->cost ?? 0))
            ->setExportedAt($model->exported_at)
            ->setExportedBy($model->exported_by);
    }
}
