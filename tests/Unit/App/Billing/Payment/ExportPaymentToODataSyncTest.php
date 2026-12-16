<?php declare(strict_types=1);

namespace Tests\Unit\App\Billing\Payment;

use App\Services\OData\ODataConfigService;
use Core\App\Billing\Payment\ExportPaymentToODataCommand;
use Core\Contracts\ODataGatewayInterface;
use Core\Domains\Billing\Claim\ClaimEntity;
use Core\Domains\Billing\Payment\PaymentEntity;
use Core\Domains\Billing\Payment\PaymentExportStatusEnum;
use Core\Domains\Billing\Payment\PaymentOdataDocumentEntity;
use Core\Domains\Billing\Payment\PaymentService;
use Core\Domains\Billing\Service\ServiceEntity;
use Core\Domains\Billing\Service\ServiceTypeEnum;
use Core\Domains\Billing\Transaction\TransactionCollection;
use Core\Domains\Billing\Transaction\TransactionEntity;
use Core\Domains\Billing\Transaction\TransactionService;
use Core\Domains\Option\OptionService;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\MockObject\MockObject;
use Tests\TestCase;

/**
 * Выгрузка платежа синхронизирует документы 1С с текущим распределением платежа:
 * существующие документы обновляются, лишние удаляются, дубли не создаются.
 */
class ExportPaymentToODataSyncTest extends TestCase
{
    private const int PAYMENT_ID = 5;

    private ODataGatewayInterface&MockObject  $api;
    private TransactionService&MockObject     $transactionService;
    private InMemoryPaymentOdataDocumentRepository $repository;
    private ExportPaymentToODataCommand       $command;

    /** @var TransactionEntity[] */
    private array $transactions = [];
    private int   $refSeq       = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Storage::fake('local');
        Storage::disk('local')->put('odata-config.json', json_encode([
            'organization_key' => 'org-key',
            'account_key'      => 'acc-key',
            'contragent_key'   => 'cont-key',
            'proceeds'         => ['operation' => 'ЦелевоеФинансирование', 'basis_key' => 'proceeds-basis'],
        ]));

        $this->api                = $this->createMock(ODataGatewayInterface::class);
        $this->repository         = new InMemoryPaymentOdataDocumentRepository();
        $this->transactionService = $this->createMock(TransactionService::class);

        $paymentService = $this->createMock(PaymentService::class);
        $paymentService->method('getById')->willReturn(
            new PaymentEntity()->setId(self::PAYMENT_ID)->setCost(1000.0)->setVerified(true)->setName('Платёж')->setPaidAt('2026-08-15 10:30:00'),
        );

        $this->transactionService->method('getByPaymentId')
            ->willReturnCallback(fn() => new TransactionCollection($this->transactions));
        $this->transactionService->method('getById')
            ->willReturnCallback(fn(int $id) => array_find($this->transactions, static fn($t) => $t->getId() === $id));

        $this->api->method('postDocument')
            ->willReturnCallback(fn() => ['Ref_Key' => 'new-' . ++$this->refSeq, 'Number' => (string) $this->refSeq]);
        $this->api->method('patchDocument')->willReturn([]);

        $this->command = new ExportPaymentToODataCommand(
            $this->api,
            $this->repository,
            $paymentService,
            $this->transactionService,
            $this->createMock(OptionService::class),
            new ODataConfigService(),
            $this->createMock(\Core\Contracts\EventDispatcherInterface::class),
        );

        \lc::reset();
    }

    public function test_repeated_export_updates_documents_instead_of_creating_new(): void
    {
        $this->transactions = [$this->claimTx(10, 600.0)];

        $this->api->expects($this->exactly(2))->method('postDocument');
        $this->api->expects($this->exactly(2))->method('patchDocument');

        $this->command->exportPayment(self::PAYMENT_ID);
        $this->command->exportPayment(self::PAYMENT_ID);

        $this->assertCount(2, $this->repository->getByPaymentId(self::PAYMENT_ID));
    }

    public function test_document_is_dated_by_payment_date(): void
    {
        $this->transactions = [$this->claimTx(10, 1000.0)];

        $this->api->expects($this->once())->method('postDocument')->with(
            $this->anything(),
            $this->callback(fn(array $p) => $p['Date'] === '2026-08-15T10:30:00'),
        )->willReturn(['Ref_Key' => 'r', 'Number' => '1']);

        $this->command->exportPayment(self::PAYMENT_ID);
    }

    public function test_transaction_document_belongs_to_payment(): void
    {
        $this->transactions = [$this->claimTx(10, 1000.0)];

        $this->command->exportPayment(self::PAYMENT_ID);

        $docs = $this->repository->getByPaymentId(self::PAYMENT_ID);
        $this->assertCount(1, $docs);
        $this->assertSame(10, $docs[0]->getTransactionId());
        $this->assertSame(PaymentExportStatusEnum::EXPORTED, $docs[0]->getOdataStatus());
    }

    public function test_proceeds_document_is_deleted_in_1c_when_payment_fully_allocated(): void
    {
        $this->exportedDoc(null, PaymentOdataDocumentEntity::BASIS_PROCEEDS, 'old-proceeds');
        $this->transactions = [$this->claimTx(10, 1000.0)];

        $this->api->expects($this->once())->method('deleteDocument')->with($this->anything(), 'old-proceeds');

        $this->command->exportPayment(self::PAYMENT_ID);

        $docs = $this->repository->getByPaymentId(self::PAYMENT_ID);
        $this->assertCount(1, $docs);
        $this->assertSame('membership', $docs[0]->getBasis());
    }

    public function test_document_of_removed_transaction_is_deleted_in_1c(): void
    {
        $this->exportedDoc(null, 'membership', 'orphan');
        $this->transactions = [new TransactionEntity()->setId(20)->setPaymentId(self::PAYMENT_ID)->setCost(1000.0)];

        $this->api->expects($this->once())->method('deleteDocument')->with($this->anything(), 'orphan');

        $this->command->exportPayment(self::PAYMENT_ID);

        $docs = $this->repository->getByPaymentId(self::PAYMENT_ID);
        $this->assertCount(1, $docs);
        $this->assertSame(PaymentOdataDocumentEntity::BASIS_PROCEEDS, $docs[0]->getBasis());
        $this->assertSame(1000.0, $docs[0]->getCost());
    }

    public function test_document_follows_its_transaction_when_it_gets_allocated(): void
    {
        $this->exportedDoc(10, PaymentOdataDocumentEntity::BASIS_PROCEEDS, 'ref-10');
        $this->transactions = [$this->claimTx(10, 1000.0)];

        $this->api->expects($this->never())->method('postDocument');
        $this->api->expects($this->never())->method('deleteDocument');
        $this->api->expects($this->once())->method('patchDocument')->with(
            $this->anything(),
            'ref-10',
            $this->callback(fn(array $p) => $p['ВидОперации'] === 'membership-op'),
        );

        $this->command->exportPayment(self::PAYMENT_ID);

        $this->assertSame('membership', $this->repository->getByPaymentId(self::PAYMENT_ID)[0]->getBasis());
    }

    public function test_failed_1c_delete_keeps_document_for_retry(): void
    {
        $this->exportedDoc(null, PaymentOdataDocumentEntity::BASIS_PROCEEDS, 'old-proceeds');
        $this->transactions = [$this->claimTx(10, 1000.0)];

        $this->api->method('deleteDocument')->willThrowException(new \RuntimeException('1С недоступна'));

        $this->command->exportPayment(self::PAYMENT_ID);

        $this->assertCount(2, $this->repository->getByPaymentId(self::PAYMENT_ID));
        $this->assertSame([self::PAYMENT_ID], $this->repository->getPaymentIdsToSync());
    }

    public function test_export_pending_cleans_up_orphan_documents(): void
    {
        $this->exportedDoc(null, 'membership', 'orphan');
        $this->transactions = [new TransactionEntity()->setId(20)->setPaymentId(self::PAYMENT_ID)->setCost(1000.0)];

        $this->api->expects($this->once())->method('deleteDocument')->with($this->anything(), 'orphan');

        $this->command->exportPending();

        $this->assertSame([], $this->repository->getPaymentIdsToSync());
    }

    private function claimTx(int $id, float $cost): TransactionEntity
    {
        $service = new ServiceEntity()
            ->setId(1)
            ->setType(ServiceTypeEnum::MEMBERSHIP_FEE)
            ->setName('Членские')
            ->setOdataOperation('membership-op')
            ->setOdataBasisKey('membership-basis');

        return new TransactionEntity()
            ->setId($id)
            ->setPaymentId(self::PAYMENT_ID)
            ->setClaimId(100 + $id)
            ->setCost($cost)
            ->setClaim(new ClaimEntity()->setId(100 + $id)->setName('Членские')->setService($service));
    }

    private function exportedDoc(?int $transactionId, string $basis, string $refKey): void
    {
        $this->repository->add(new PaymentOdataDocumentEntity()
            ->setPaymentId(self::PAYMENT_ID)
            ->setTransactionId($transactionId)
            ->setBasis($basis)
            ->setCost(1000.0)
            ->setOdataRefKey($refKey)
            ->setOdataStatus(PaymentExportStatusEnum::EXPORTED));
    }
}
