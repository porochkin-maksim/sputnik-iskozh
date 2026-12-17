<?php declare(strict_types=1);

namespace Core\App\Billing\Invoice;

use App\Imports\Payments\PaymentsImport;
use App\Imports\Payments\Sheet;
use Core\Contracts\EventDispatcherInterface;
use Core\Domains\Account\AccountEntity;
use Core\Domains\Billing\Events\ImportPaymentData;
use Core\Domains\Billing\Events\ImportPaymentsSaveRequested;
use Core\Domains\Billing\Invoice\InvoiceSearcher;
use Core\Domains\Billing\Invoice\InvoiceService;
use Core\Domains\Billing\Kopecks;
use Core\Domains\Billing\Period\PeriodEntity;
use Core\Domains\Infra\DbLock\Enum\LockNameEnum;
use Core\Domains\Infra\DbLock\Service\LockService;
use Core\Domains\Shared\ValueObjects\UploadedFile;
use Core\Exceptions\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;

readonly class InvoiceImportService
{
    public function __construct(
        private InvoiceService           $invoiceService,
        private LockService              $lockService,
        private EventDispatcherInterface $eventDispatcher,
    )
    {
    }

    public function parseFile(
        UploadedFile  $fileMain,
        ?UploadedFile $filePrev,
        PeriodEntity  $period,
        string        $colAccrued,
        string        $colPaid,
        string        $colDebt,
    ): array
    {
        $spreadsheet = IOFactory::load($fileMain->getPath());

        $import    = new PaymentsImport($colAccrued, $colPaid, $colDebt, $spreadsheet->getSheetCount());
        $sheetsDataPrev = [];

        $sheets = $import->sheets();
        foreach ($spreadsheet->getAllSheets() as $i => $worksheet) {
            $sheets[$i]->array($worksheet->toArray(null, true, false));
        }

        if ($filePrev) {
            $spreadsheetPrev = IOFactory::load($filePrev->getPath());
            $importOld = new PaymentsImport($colAccrued, $colPaid, $colDebt, $spreadsheetPrev->getSheetCount());
            $sheetsPrev      = $importOld->sheets();
            foreach ($spreadsheetPrev->getAllSheets() as $i => $worksheet) {
                $sheetsPrev[$i]->array($worksheet->toArray(null, true, false));
            }
            $sheetsDataPrev = $importOld->getSheetsData();
        }

        $sheetsData = $import->getSheetsData();

        $invoices = [];

        foreach ($this->invoiceService->search(
            new InvoiceSearcher()
                ->setPeriodId($period->getId())
                ->setWithAccount(),
        )->getItems() as $invoice) {
            /** @var AccountEntity $account */
            $account = $invoice->getAccount();

            $invoices[$account->getNumber()] = [
                InvoiceImportItem::ACCOUNT_NUMBER => $account->getNumber(),
                InvoiceImportItem::ACCOUNT_ID     => $account->getId(),
                InvoiceImportItem::INVOICE_ID     => $invoice->getId(),
                InvoiceImportItem::INVOICE_MAIN   => Kopecks::rubles(Kopecks::from($invoice->getPayable()) - Kopecks::from($invoice->getDebt())),
                InvoiceImportItem::INVOICE_COST   => $invoice->getPayable(),
                InvoiceImportItem::INVOICE_PAID   => $invoice->getPaid(),
                InvoiceImportItem::INVOICE_DELTA  => $invoice->getDelta(),
                InvoiceImportItem::INVOICE_DEBT   => $invoice->getDebt(),
            ];
        }

        $result = [];

        foreach ($sheetsData as $sheetIndex => $rows) {
            $district    = $sheetIndex + 1;
            $sheetResult = [
                'district' => $district,
                'items'    => [],
            ];

            $previousRows = $sheetsDataPrev[$sheetIndex] ?? [];
            $previousByAccount = array_column($previousRows, null, Sheet::ACCOUNT_NUMBER);
            if (count($previousByAccount) !== count($previousRows)) {
                throw new ValidationException([], "Повтор номера участка в предыдущем файле, район {$district}");
            }
            foreach ($rows as $row) {
                $accountNumber = $row[Sheet::ACCOUNT_NUMBER];
                $previous = $previousByAccount[$accountNumber] ?? [];
                $invoice       = $invoices[$accountNumber] ?? null;

                $dto = InvoiceImportItem::fromArray([
                    InvoiceImportItem::ACCOUNT_NUMBER => $accountNumber,
                    InvoiceImportItem::INVOICE_ID     => $invoice[InvoiceImportItem::INVOICE_ID] ?? null,
                    InvoiceImportItem::ACCOUNT_ID     => $invoice[InvoiceImportItem::ACCOUNT_ID] ?? null,
                    InvoiceImportItem::INVOICE_MAIN   => $invoice[InvoiceImportItem::INVOICE_MAIN] ?? null,
                    InvoiceImportItem::INVOICE_COST   => $invoice[InvoiceImportItem::INVOICE_COST] ?? null,
                    InvoiceImportItem::INVOICE_PAID   => $invoice[InvoiceImportItem::INVOICE_PAID] ?? null,
                    InvoiceImportItem::INVOICE_DELTA  => $invoice[InvoiceImportItem::INVOICE_DELTA] ?? null,
                    InvoiceImportItem::INVOICE_DEBT   => $invoice[InvoiceImportItem::INVOICE_DEBT] ?? null,
                    InvoiceImportItem::COST           => Kopecks::rubles(Kopecks::from($row[Sheet::COST]) - Kopecks::from($previous[Sheet::COST] ?? 0)),
                    InvoiceImportItem::PAID           => Kopecks::rubles(Kopecks::from($row[Sheet::PAID]) - Kopecks::from($previous[Sheet::PAID] ?? 0)),
                    InvoiceImportItem::DEBT           => Kopecks::rubles(Kopecks::from($row[Sheet::DEBT]) - Kopecks::from($previous[Sheet::DEBT] ?? 0)),
                ]);

                $sheetResult['items'][] = $dto;
            }

            $result[] = $sheetResult;
        }

        return $result;
    }

    public function savePayments(array $paymentsData, ?string $name = null): void
    {
        $lockName = LockNameEnum::SAVE_IMPORT_PAYMENTS_JOB;

        $normalizedPaymentsData = array_map(
            static fn(array $paymentData): ImportPaymentData => ImportPaymentData::fromArray($paymentData + ['name' => $name]),
            $paymentsData,
        );

        if ( ! $this->lockService->acquire($lockName)) {
            abort(403, 'Задача уже запущена');
        }

        $this->eventDispatcher->dispatch(
            new ImportPaymentsSaveRequested($normalizedPaymentsData, $lockName),
        );
    }
}
