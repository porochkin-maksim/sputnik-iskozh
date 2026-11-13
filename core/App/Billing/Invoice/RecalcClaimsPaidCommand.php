<?php declare(strict_types=1);

namespace Core\App\Billing\Invoice;

use Core\Domains\Account\AccountIdEnum;
use Core\Domains\Billing\Claim\ClaimCollection;
use Core\Domains\Billing\Claim\ClaimEntity;
use Core\Domains\Billing\Claim\ClaimService;
use Core\Domains\Billing\Invoice\InvoiceEntity;
use Core\Domains\Billing\Invoice\InvoiceSearcher;
use Core\Domains\Billing\Invoice\InvoiceService;
use Core\Domains\Billing\Invoice\InvoiceTypeEnum;
use Core\Domains\Billing\Payment\PaymentService;
use Core\Domains\Billing\Payment\PaymentSourceTypeEnum;
use Core\Domains\Billing\Period\PeriodService;
use Core\Domains\Billing\Service\ServiceTypeEnum;
use Core\Domains\Billing\Transaction\TransactionCollection;
use Core\Domains\Billing\Transaction\TransactionEntity;
use Core\Domains\Billing\Transaction\TransactionFactory;
use Core\Domains\Billing\Transaction\TransactionSearcher;
use Core\Domains\Billing\Transaction\TransactionService;
readonly class RecalcClaimsPaidCommand
{
    public function __construct(
        private InvoiceService     $invoiceService,
        private ClaimService       $claimService,
        private TransactionService $transactionService,
        private PaymentService     $paymentService,
        private PeriodService      $periodService,
    )
    {
    }

    /**
     * Распределяет нераспределённые транзакции по счетам account,
     * проходя по всем открытым периодам от самого старого к новому.
     * Старый долг гасится первым.
     */
    public function executeForAccount(int $accountId): void
    {
        $periods = $this->periodService->getOpenPeriodsAsc();

        foreach ($periods as $period) {
            $invoice = $this->invoiceService->search(
                InvoiceSearcher::make()
                    ->setAccountId($accountId)
                    ->setPeriodId($period->getId())
                    ->setType(InvoiceTypeEnum::REGULAR)
                    ->setLimit(1),
            )->getItems()->first();

            if ($invoice === null) {
                continue;
            }

            $this->execute($invoice->getId());
        }
    }

    public function execute(int $invoiceId, bool $redistribute = true): void
    {
        $invoice = $this->invoiceService->search(
            new InvoiceSearcher()->setId($invoiceId)->setWithClaims(),
        )->getItems()->first();

        if ($invoice === null) {
            return;
        }

        $claims = $this->claimService->getByInvoiceIdSorted($invoiceId)->sortByServiceTypes();

        if ($claims->isEmpty()) {
            $this->recalcInvoice($invoice, new ClaimCollection());

            return;
        }

        // пересчитываем cost из tariff × quantity
        foreach ($claims as $claim) {
            $claim->setQuantity($claim->getQuantity() ? : 1.00);
            $claim->setCost((float) $claim->getTariff() * (float) $claim->getQuantity());
        }

        // расходные счета (OUTCOME) не требуют оплаты — сразу полностью оплачены
        if ($invoice->getType() === InvoiceTypeEnum::OUTCOME) {
            $totalCost = 0.0;
            foreach ($claims as $claim) {
                $claim->setPaid($claim->getCost());
                $totalCost += (float) $claim->getCost();
            }
            $this->claimService->saveCollection($claims);

            $invoice
                ->setCost(round($totalCost, 2))
                ->setPaid(round($totalCost, 2))
                ->setDebt(0.0)
                ->setRounding(0.0)
            ;
            $this->invoiceService->save($invoice);

            return;
        }

        // существующая оплата из уже распределённых транзакций
        $claimIds    = array_values(array_filter(
            $claims->map(fn(ClaimEntity $c) => $c->getId())->toArray(),
        ));
        $allocatedTx = $this->transactionService->getByClaimsIds($claimIds);

        $paidByClaim = [];
        foreach ($allocatedTx as $tx) {
            $cid               = $tx->getClaimId();
            $paidByClaim[$cid] = ($paidByClaim[$cid] ?? 0.0) + (float) $tx->getCost();
        }

        // если стоимость уменьшилась — избыток отпускаем в unallocated
        foreach ($claims as $claim) {
            $existingTotal = $paidByClaim[$claim->getId()] ?? 0.0;
            $excess        = (float) $existingTotal - (float) $claim->getCost();

            if ($excess <= 0) {
                $claim->setPaid($existingTotal);
                continue;
            }

            $claimTx = $this->transactionService->getByClaimsIdsSorted([$claim->getId()]);

            foreach ($claimTx as $tx) {
                if ($excess <= 0) {
                    break;
                }

                $released      = $this->releaseFromClaim($tx, $excess);
                $excess        -= $released;
                $existingTotal -= $released;
            }

            $claim->setPaid($existingTotal);
        }

        if ($redistribute) {
            // распределяем нераспределённые транзакции участка
            $paymentIds  = $this->paymentService->getVerifiedByAccount($invoice->getAccountId())->getIds();
            $unallocated = $paymentIds !== []
                ? $this->transactionService->getUnallocatedBypaymentIds($paymentIds)
                : new TransactionCollection();

            if ( ! $unallocated->isEmpty()) {
                $transactionFactory = new TransactionFactory();

                foreach ($claims as $claim) {
                    $remaining = (float) $claim->getCost() - (float) $claim->getPaid();
                    if ($remaining <= 0) {
                        continue;
                    }

                    foreach ($unallocated as $tx) {
                        if ($remaining <= 0) {
                            break;
                        }
                        if ($tx->getClaimId() !== null || (float) $tx->getCost() <= 0) {
                            continue;
                        }

                        $txCost = (float) $tx->getCost();
                        $toPay  = min($remaining, $txCost);

                        $claimType = match ($claim->getService()?->getType()) {
                            ServiceTypeEnum::MEMBERSHIP_FEE => PaymentSourceTypeEnum::MEMBERSHIP,
                            ServiceTypeEnum::ELECTRIC_TARIFF => PaymentSourceTypeEnum::ELECTRIC,
                            default => PaymentSourceTypeEnum::TARGET,
                        };

                        if ($toPay >= $txCost) {
                            $tx->setClaimId($claim->getId());
                            $tx->setType($claimType);
                            $this->transactionService->save($tx);
                        }
                        else {
                            $tx->setCost($txCost - $toPay);
                            $this->transactionService->save($tx);

                            $newTx = $transactionFactory->makeDefault()
                                ->setPaymentId($tx->getPaymentId())
                                ->setClaimId($claim->getId())
                                ->setCost($toPay)
                                ->setType($claimType);
                            $this->transactionService->save($newTx);
                        }

                        $remaining -= $toPay;
                        $claim->setPaid(($claim->getPaid() ?? 0.0) + $toPay);
                    }
                }
            }
        }

        $this->claimService->saveCollection($claims);
        $this->recalcInvoice($invoice, $claims);
    }

    /**
     * Отпускает сумму из распределённой транзакции обратно в unallocated.
     * Если у того же платежа уже есть нераспределённая транзакция — сливает в неё,
     * вместо создания новой orphan-транзакции.
     */
    private function releaseFromClaim(TransactionEntity $tx, float $amount): float
    {
        $paymentId = $tx->getPaymentId();
        $txCost    = (float) $tx->getCost();
        $released  = min($amount, $txCost);

        if ($released <= 0) {
            return 0.0;
        }

        $existing = $this->transactionService->search(new TransactionSearcher()
            ->setPaymentId($paymentId)
            ->setClaimId(null),
        )->getItems()->first();

        if ($existing) {
            $existing->setCost((float) $existing->getCost() + $released);
            $this->transactionService->save($existing);

            if ($released >= $txCost) {
                $this->transactionService->deleteById($tx->getId());
            }
            else {
                $tx->setCost($txCost - $released);
                $this->transactionService->save($tx);
            }
        }
        else {
            if ($released >= $txCost) {
                $tx->setClaimId(null);
                $this->transactionService->save($tx);
            }
            else {
                $tx->setCost($txCost - $released);
                $this->transactionService->save($tx);

                $newTx = new TransactionFactory()->makeDefault()
                    ->setPaymentId($paymentId)
                    ->setClaimId(null)
                    ->setCost($released)
                ;
                $this->transactionService->save($newTx);
            }
        }

        return $released;
    }

    private function recalcInvoice(InvoiceEntity $invoice, ClaimCollection $claims): void
    {
        $totalCost  = 0.0;
        $totalPaid  = 0.0;
        $debtAmount = 0.0;
        foreach ($claims as $claim) {
            $totalCost += (float) $claim->getCost();
            $totalPaid += (float) $claim->getPaid();
            if ($claim->getService()?->getType()?->isDebt()) {
                $debtAmount += (float) $claim->getCost();
            }
        }

        if ($invoice->getAccountId() === AccountIdEnum::SNT->value) {
            $rounding    = 0.0;
            $invoiceCost = round($totalCost, 2);
        }
        else {
            $cents = $totalCost - (float) (int) $totalCost;
            if ($cents >= 0.50) {
                $rounding    = 1.0 - $cents;
                $invoiceCost = (float) ((int) $totalCost + 1);
            }
            else {
                $rounding    = -$cents;
                $invoiceCost = (float) (int) $totalCost;
            }
        }

        // debt пропорционально округлённой стоимости
        $adjustedDebt = $totalCost > 0
            ? round($debtAmount / $totalCost * $invoiceCost, 2)
            : 0.0;

        $invoice->setCost($invoiceCost);
        $invoice->setPaid($totalPaid);
        $invoice->setDebt($adjustedDebt);
        $invoice->setRounding($rounding);

        $this->invoiceService->save($invoice);
    }
}
