<?php declare(strict_types=1);

namespace Core\App\Billing\Payment;

use Core\Domains\Billing\Events\PaymentExportFailed;
use Core\Contracts\EventDispatcherInterface;
use App\Services\OData\ODataConfigService;
use Carbon\Carbon;
use Core\Contracts\ODataGatewayInterface;
use Core\Domains\Billing\Payment\PaymentEntity;
use Core\Domains\Billing\Payment\PaymentExportStatusEnum;
use Core\Domains\Billing\Payment\PaymentOdataDocumentEntity;
use Core\Domains\Billing\Payment\PaymentOdataDocumentRepositoryInterface;
use Core\Domains\Billing\Payment\PaymentService;
use Core\Domains\Billing\Service\ServiceEntity;
use Core\Domains\Billing\Service\ServiceTypeEnum;
use Core\Domains\Billing\Transaction\TransactionService;
use Core\Domains\Option\Enums\OptionEnum;
use Core\Domains\Option\Models\DataDTO\OdataExportFrom;
use Core\Domains\Option\OptionService;
use Core\Exceptions\ValidationException;
use Throwable;

readonly class ExportPaymentToODataCommand
{
    private const string ENTITY_SET      = 'Document_ПоступлениеНаРасчетныйСчет';
    private const string CONTRAGENT_TYPE = 'StandardODATA.Catalog_Контрагенты';

    private const array BASIS_NAMES = [
        'proceeds'   => 'Прочие поступления',
        'membership' => 'Членские взносы',
        'electric'   => 'Электроэнергия',
        'target'     => 'Целевые мероприятия',
    ];

    public function __construct(
        private ODataGatewayInterface                   $api,
        private PaymentOdataDocumentRepositoryInterface $repository,
        private PaymentService                          $paymentService,
        private TransactionService                      $transactionService,
        private OptionService                           $optionService,
        private ODataConfigService                      $configService,
        private EventDispatcherInterface $events,
    )
    {
    }

    public function exportPending(): void
    {
        foreach ($this->repository->getPaymentIdsToSync($this->resolveExportFrom()) as $paymentId) {
            try {
                $this->exportPayment($paymentId);
            }
            catch (ValidationException) {
                // платёж не подлежит выгрузке (не подтверждён / раньше порога) — пропускаем
            }
        }
    }

    /**
     * Синхронизирует документы 1С с текущим распределением платежа:
     * по документу на каждую распределённую транзакцию и один на нераспределённый остаток.
     * Существующие документы обновляются, лишние удаляются из 1С.
     */
    public function exportPayment(int $paymentId): void
    {
        $payment = $this->paymentService->getById($paymentId);

        if ( ! $payment) {
            throw new ValidationException([], 'Платёж не найден');
        }
        if ( ! $payment->isVerified()) {
            throw new ValidationException([], 'Платёж не подтверждён');
        }

        $from = $this->resolveExportFrom();
        if ($from !== null && $payment->getPaidAt()?->lt($from)) {
            throw new ValidationException([], 'Дата платежа раньше порога выгрузки в 1С');
        }

        $existing  = $this->repository->getByPaymentId($paymentId);
        $allocated = 0.0;
        $synced    = [];

        foreach ($this->transactionService->getByPaymentId($paymentId) as $tx) {
            if ($tx->getClaimId() === null) {
                continue;
            }

            $allocated += (float) $tx->getCost();
            if ((float) $tx->getCost() <= 0) {
                continue;
            }

            $service = $tx->getClaim()?->getService();
            $basis   = $this->resolveBasisByService($service?->getType());
            $doc     = $this->takeDocument($existing, static fn($d) => $d->getTransactionId() === $tx->getId())
                ?? $this->repository->createForTransaction($paymentId, $tx->getId(), $basis, (float) $tx->getCost());

            $doc->setBasis($basis)->setCost((float) $tx->getCost());
            $this->exportSingle($doc, $service);
            $synced[] = $doc->getId();
        }

        $rest = (float) $payment->getCost() - $allocated;
        if ($rest > 0) {
            $doc = $this->takeDocument($existing, static fn($d) => $d->getBasis() === PaymentOdataDocumentEntity::BASIS_PROCEEDS)
                ?? $this->repository->createForPayment($paymentId, PaymentOdataDocumentEntity::BASIS_PROCEEDS, $rest);

            $doc->setTransactionId(null)->setCost($rest);
            $this->exportSingle($doc);
            $synced[] = $doc->getId();
        }

        foreach ($existing as $obsolete) {
            if ( ! in_array($obsolete->getId(), $synced, true)) {
                $this->removeDocument($obsolete);
            }
        }
    }

    /**
     * Удаляет документы платежа из 1С перед удалением платежа.
     *
     * @throws ValidationException если хотя бы один документ не удалось удалить из 1С
     */
    public function deleteForPayment(int $paymentId): void
    {
        foreach ($this->repository->getByPaymentId($paymentId) as $doc) {
            if ( ! $this->removeDocument($doc)) {
                throw new ValidationException([], 'Не удалось удалить документ из 1С: ' . $doc->getOdataError());
            }
        }
    }

    public function exportSingle(PaymentOdataDocumentEntity $doc, ?ServiceEntity $service = null): void
    {
        try {
            $payload = $this->buildPayload($doc, $service);

            if ($doc->getOdataRefKey()) {
                $this->api->patchDocument(self::ENTITY_SET, $doc->getOdataRefKey(), $payload);
            }
            else {
                $response = $this->api->postDocument(self::ENTITY_SET, $payload);
                $doc->setOdataRefKey($response['Ref_Key'] ?? null);
                $doc->setOdataNumber($response['Number'] ?? null);
            }

            $doc->setOdataStatus(PaymentExportStatusEnum::EXPORTED);
            $doc->setExportedAt(Carbon::now());
            $doc->setExportedBy(\lc::user()?->getId());
            $doc->setOdataError(null);
            $this->repository->save($doc);
        }
        catch (Throwable $e) {
            $wasError = $doc->getOdataStatus() === PaymentExportStatusEnum::ERROR;

            $doc->setOdataStatus(PaymentExportStatusEnum::ERROR);
            $doc->setOdataError($e->getMessage());
            $this->repository->save($doc);

            if ( ! $wasError) {
                $this->events->dispatch(new PaymentExportFailed($doc->getId()));
            }
        }
    }

    /**
     * @param PaymentOdataDocumentEntity[] $docs
     */
    private function takeDocument(array &$docs, callable $match): ?PaymentOdataDocumentEntity
    {
        foreach ($docs as $key => $doc) {
            if ($match($doc)) {
                unset($docs[$key]);

                return $doc;
            }
        }

        return null;
    }

    private function removeDocument(PaymentOdataDocumentEntity $doc): bool
    {
        try {
            if ($doc->getOdataRefKey()) {
                $this->api->deleteDocument(self::ENTITY_SET, $doc->getOdataRefKey());
            }
        }
        catch (Throwable $e) {
            $doc->setOdataStatus(PaymentExportStatusEnum::ERROR);
            $doc->setOdataError($e->getMessage());
            $this->repository->save($doc);

            return false;
        }

        $this->repository->delete($doc);

        return true;
    }

    private function resolveBasisByService(?ServiceTypeEnum $serviceType): string
    {
        return match ($serviceType) {
            ServiceTypeEnum::MEMBERSHIP_FEE   => 'membership',
            ServiceTypeEnum::ELECTRIC_TARIFF  => 'electric',
            default                           => 'target',
        };
    }

    private function resolveExportFrom(): ?Carbon
    {
        $option = $this->optionService->getById(OptionEnum::ODATA_EXPORT_FROM->value);
        $data   = $option?->getData();
        $date   = $data instanceof OdataExportFrom
            ? $data->getDate()
            : null;

        return $date ? Carbon::parse($date)->startOfDay() : null;
    }

    private function buildPayload(PaymentOdataDocumentEntity $doc, ?ServiceEntity $service = null): array
    {
        $config     = $this->configService->all();
        $proceeds   = $this->configService->proceeds();
        $isProceeds = $doc->getBasis() === PaymentOdataDocumentEntity::BASIS_PROCEEDS;
        $paymentId  = $this->resolvePaymentId($doc);
        $payment    = $paymentId !== null ? $this->paymentService->getById($paymentId) : null;

        $organizationKey = $config['organization_key'] ?? null;
        $accountKey      = $config['account_key'] ?? null;
        $contragentKey   = $config['contragent_key'] ?? null;

        if ($organizationKey === null || $organizationKey === '') {
            throw new ValidationException([], 'Не настроены параметры выгрузки в 1С: заполните odata-config.json (organization_key)');
        }
        if ($accountKey === null || $accountKey === '') {
            throw new ValidationException([], 'Не настроены параметры выгрузки в 1С: заполните odata-config.json (account_key)');
        }
        if ($contragentKey === null || $contragentKey === '') {
            throw new ValidationException([], 'Не настроены параметры выгрузки в 1С: заполните odata-config.json (contragent_key)');
        }

        $operation = $isProceeds
            ? $proceeds['operation'] ?? null
            : $service?->getOdataOperation();

        $basisKey = $isProceeds
            ? $proceeds['basis_key'] ?? null
            : $service?->getOdataBasisKey();

        $contractKey = $isProceeds
            ? null
            : $service?->getOdataContractKey();

        $articleKey = $isProceeds
            ? null
            : $service?->getOdataArticleKey();

        if ($operation === null || $operation === '') {
            throw new ValidationException([], 'Не настроена операция для выгрузки в 1С' . ($isProceeds ? ': заполните proceeds.operation в odata-config.json' : ': заполните odata_operation на услуге'));
        }
        if ($basisKey === null || $basisKey === '') {
            throw new ValidationException([], 'Не настроено основание финансирования для выгрузки в 1С' . ($isProceeds ? ': заполните proceeds.basis_key в odata-config.json' : ': заполните odata_basis_key на услуге'));
        }

        $payload = [
            'Организация_Key'             => $organizationKey,
            'СчетОрганизации_Key'         => $accountKey,
            'ВидОперации'                 => $operation,
            'Контрагент'                  => $contragentKey,
            'Контрагент_Type'             => self::CONTRAGENT_TYPE,
            'СуммаДокумента'              => $doc->getCost(),
            'Date'                        => ($payment?->getPaidAt() ?? Carbon::now())->format('Y-m-d\TH:i:s'),
            'НазначениеПлатежа'           => $this->resolveDescription($doc, $paymentId, $payment),
            'ОснованиеФинансирования_Key' => $basisKey,
            'Posted'                      => true,
        ];

        if ($contractKey !== null && $contractKey !== '') {
            $payload['ДоговорКонтрагента_Key'] = $contractKey;
        }

        if ($articleKey !== null && $articleKey !== '') {
            $payload['СтатьяДвиженияДенежныхСредств_Key'] = $articleKey;
        }

        return $payload;
    }

    private function resolvePaymentId(PaymentOdataDocumentEntity $doc): ?int
    {
        if ($doc->getPaymentId() !== null) {
            return $doc->getPaymentId();
        }

        return $doc->getTransactionId() !== null
            ? $this->transactionService->getById($doc->getTransactionId())?->getPaymentId()
            : null;
    }

    private function resolveDescription(PaymentOdataDocumentEntity $doc, ?int $paymentId, ?PaymentEntity $payment): string
    {
        $txId = $doc->getTransactionId();
        if ($txId !== null && $paymentId !== null) {
            foreach ($this->transactionService->getByPaymentId($paymentId) as $t) {
                if ($t->getId() !== $txId) {
                    continue;
                }

                $claim = $t->getClaim();
                if ($claim?->getName()) {
                    return $claim->getName();
                }
                if ($claim?->getService()?->getName()) {
                    return $claim->getService()->getName();
                }

                break;
            }
        }

        if ($payment?->getName()) {
            return $payment->getName();
        }
        if ($payment?->getComment()) {
            return $payment->getComment();
        }

        return self::BASIS_NAMES[$doc->getBasis()] ?? $doc->getBasis();
    }
}
