<?php declare(strict_types=1);

namespace Tests\Unit\App\Billing\Invoice;

use Core\App\Billing\Invoice\InvoiceImportService;
use Core\Contracts\EventDispatcherInterface;
use Core\Domains\Billing\Invoice\InvoiceService;
use Core\Domains\Infra\DbLock\Enum\LockNameEnum;
use Core\Domains\Infra\DbLock\Service\LockService;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class InvoiceImportServiceTest extends TestCase
{
    private InvoiceService           $invoiceService;
    private LockService              $lockService;
    private EventDispatcherInterface $eventDispatcher;
    private InvoiceImportService     $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->invoiceService  = $this->createMock(InvoiceService::class);
        $this->lockService     = $this->createMock(LockService::class);
        $this->eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $this->service         = new InvoiceImportService(
            $this->invoiceService,
            $this->lockService,
            $this->eventDispatcher,
        );
    }

    public function test_difference_uses_unformatted_values_from_both_files(): void
    {
        $files = [];
        $streams = [];
        foreach ([1.14, 1.13] as $amount) {
            $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $sheet = $book->getActiveSheet();
            $sheet->fromArray([[null, 1, null, $amount, '=D1', '=-D1']]);
            if ($amount === 1.13) {
                $sheet->insertNewRowBefore(1);
                $sheet->fromArray([[null, 2, null, 10, 10, 0]]);
            }
            $sheet->getStyle('D1:F2')->getNumberFormat()->setFormatCode('#,##0');
            $streams[] = $stream = tmpfile();
            $path = stream_get_meta_data($stream)['uri'];
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);
            $files[] = new \Core\Domains\Shared\ValueObjects\UploadedFile('test.xlsx', $path, '', filesize($path), '');
        }
        $this->invoiceService->method('search')->willReturn(new \Core\Domains\Billing\Invoice\InvoiceSearchResponse());
        $period = (new \Core\Domains\Billing\Period\PeriodEntity())->setId(1);
        $result = $this->service->parseFile($files[0], $files[1], $period, 'D', 'E', 'F');
        $item = $result[0]['items'][0]->jsonSerialize();
        $this->assertSame(0.01, $item['cost']);
        $this->assertSame(0.01, $item['paid']);
        $this->assertSame(-0.01, $item['debt']);
    }

    public function test_save_payments_throws_when_lock_unavailable(): void
    {
        $this->lockService->method('acquire')
            ->with(LockNameEnum::SAVE_IMPORT_PAYMENTS_JOB)
            ->willReturn(false)
        ;

        $this->eventDispatcher->expects($this->never())->method('dispatch');

        try {
            $this->service->savePayments([]);
            $this->fail('Expected HttpException');
        }
        catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_invalid_amount_is_rejected_before_import_lock(): void
    {
        $this->lockService->expects($this->never())->method('acquire');
        $this->eventDispatcher->expects($this->never())->method('dispatch');
        $this->expectException(\Core\Exceptions\ValidationException::class);
        $this->service->savePayments([['invoice_id' => 1, 'amount' => '10.01 руб']]);
    }

    public function test_save_payments_dispatches_event(): void
    {
        $this->lockService->expects($this->once())
            ->method('acquire')
            ->with(LockNameEnum::SAVE_IMPORT_PAYMENTS_JOB)
            ->willReturn(true)
        ;

        $this->eventDispatcher->expects($this->once())
            ->method('dispatch')
        ;

        $this->service->savePayments([
            ['invoice_id' => 1, 'amount' => 100.0],
        ]);
    }
}
