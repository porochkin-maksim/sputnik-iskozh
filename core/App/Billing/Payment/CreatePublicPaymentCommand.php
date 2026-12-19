<?php declare(strict_types=1);

namespace Core\App\Billing\Payment;

use Core\App\Billing\Payment\Validator\CreatePublicPaymentValidator;
use Core\Domains\Billing\Events\UnverifiedPaymentCreated;
use Core\Contracts\EventDispatcherInterface;
use Core\Contracts\DbServiceInterface;
use Core\Exceptions\ValidationException;
use Core\Domains\Account\AccountService;
use Core\Domains\Billing\Invoice\InvoiceService;
use Core\Domains\Billing\Kopecks;
use Core\Domains\Billing\Payment\PaymentFactory;
use Core\Domains\Billing\Payment\PaymentFileService;
use Core\Domains\Billing\Payment\PaymentService;
use Core\Domains\Shared\ValueObjects\UploadedFile;
use Throwable;

readonly class CreatePublicPaymentCommand
{
    public function __construct(
        private DbServiceInterface           $dbService,
        private PaymentService               $paymentService,
        private PaymentFactory               $paymentFactory,
        private PaymentFileService           $fileService,
        private AccountService               $accountService,
        private InvoiceService               $invoiceService,
        private CreatePublicPaymentValidator $validator,
        private EventDispatcherInterface $events,
    )
    {
    }

    /**
     * @param UploadedFile[] $files
     *
     * @throws Throwable
     */
    public function execute(
        ?int    $invoiceId,
        ?string $accountNumber,
        float   $cost,
        string  $text,
        string  $fullText,
        array   $files,
        ?string $idempotencyKey = null,
    ): void
    {
        $this->validator->validate($text, $cost);

        $sourceKey = $idempotencyKey !== null && trim($idempotencyKey) !== ''
            ? 'public:' . hash('sha256', trim($idempotencyKey))
            : null;

        $this->dbService->transaction(function () use (
            $invoiceId,
            $accountNumber,
            $cost,
            $text,
            $fullText,
            $files,
            $sourceKey,
        ) {
            $payment = $this->paymentFactory->makeDefault();
            $invoice = $invoiceId ? $this->invoiceService->getById($invoiceId) : null;

            if ($invoice !== null) {
                $payment
                    ->setInvoiceId($invoice->getId())
                    ->setAccountId($invoice->getAccountId())
                    ->setComment($text)
                ;
            }
            elseif ($accountNumber) {
                $account = $this->accountService->findByNumber($accountNumber);
                if ($account !== null) {
                    $payment->setAccountId($account->getId());
                }

                $payment->setComment($fullText);
            }
            else {
                $payment->setComment($fullText);
            }

            $payment->setCost($cost);
            if ($sourceKey !== null) {
                $payment->setData(['source_key' => $sourceKey]);

                $existing = $this->paymentService->findBySourceKey($sourceKey);
                if ($existing !== null) {
                    if (Kopecks::from((float) $existing->getCost()) !== Kopecks::from($cost) || $existing->getAccountId() !== $payment->getAccountId()) {
                        throw new ValidationException([], 'Платёж с таким ключом уже отправлен с другими реквизитами');
                    }

                    return;
                }
            }

            $payment = $this->paymentService->save($payment);

            $this->fileService->storePaymentFiles($files, $payment->getId());

            $this->events->dispatch(new UnverifiedPaymentCreated($payment->getId()));
        });
    }
}
