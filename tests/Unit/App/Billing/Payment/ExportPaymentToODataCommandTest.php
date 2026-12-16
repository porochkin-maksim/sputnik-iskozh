<?php declare(strict_types=1);

namespace Tests\Unit\App\Billing\Payment;

use Core\App\Billing\Payment\ExportPaymentToODataCommand;
use Core\Contracts\ODataGatewayInterface;
use Core\Domains\Billing\Claim\ClaimEntity;
use Core\Domains\Billing\Payment\PaymentEntity;
use Core\Domains\Billing\Payment\PaymentExportStatusEnum;
use Core\Domains\Billing\Payment\PaymentOdataDocumentEntity;
use Core\Domains\Billing\Payment\PaymentOdataDocumentRepositoryInterface;
use Core\Domains\Billing\Payment\PaymentService;
use Core\Domains\Billing\Service\ServiceEntity;
use Core\Domains\Billing\Transaction\TransactionCollection;
use Core\Domains\Billing\Transaction\TransactionEntity;
use Core\Domains\Billing\Transaction\TransactionService;
use Core\Domains\Option\OptionService;
use App\Services\OData\ODataConfigService;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExportPaymentToODataCommandTest extends TestCase
{
    private ODataGatewayInterface                   $api;
    private PaymentOdataDocumentRepositoryInterface $repository;
    private PaymentService                          $paymentService;
    private TransactionService                      $transactionService;
    private OptionService                           $optionService;
    private ODataConfigService                      $configService;
    private ExportPaymentToODataCommand             $command;

    private const string ENTITY_SET = 'Document_ПоступлениеНаРасчетныйСчет';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::disk('local')->put('odata-config.json', json_encode([
            'organization_key' => 'org-key',
            'account_key'      => 'acc-key',
            'contragent_key'   => 'cont-key',
            'proceeds'         => [
                'operation' => 'ЦелевоеФинансирование',
                'basis_key' => 'f2bf9c16-9e4f-11f1-8d4a-fa163ec23a57',
            ],
        ]));

        $this->api               = $this->createMock(ODataGatewayInterface::class);
        $this->repository        = $this->createMock(PaymentOdataDocumentRepositoryInterface::class);
        $this->paymentService    = $this->createMock(PaymentService::class);
        $this->transactionService = $this->createMock(TransactionService::class);
        $this->optionService     = $this->createMock(OptionService::class);
        $this->configService     = new ODataConfigService();

        $this->command = new ExportPaymentToODataCommand(
            $this->api,
            $this->repository,
            $this->paymentService,
            $this->transactionService,
            $this->optionService,
            $this->configService,
            app(\Core\Contracts\EventDispatcherInterface::class),
        );

        \lc::reset();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
    }

    public function test_export_single_proceeds_uses_proceeds_defaults(): void
    {
        $doc = (new PaymentOdataDocumentEntity())
            ->setId(1)
            ->setPaymentId(5)
            ->setBasis('proceeds')
            ->setCost(5000.0)
            ->setOdataStatus(PaymentExportStatusEnum::NONE)
        ;

        $payment = (new PaymentEntity())->setId(5)->setName('Членские взносы');
        $this->paymentService->expects($this->once())
            ->method('getById')
            ->with(5)
            ->willReturn($payment)
        ;

        $this->api->expects($this->once())
            ->method('postDocument')
            ->with(self::ENTITY_SET, $this->callback(function ($payload) {
                $this->assertSame('ЦелевоеФинансирование', $payload['ВидОперации']);
                $this->assertSame('f2bf9c16-9e4f-11f1-8d4a-fa163ec23a57', $payload['ОснованиеФинансирования_Key']);
                $this->assertArrayNotHasKey('СтатьяДвиженияДенежныхСредств_Key', $payload);
                $this->assertArrayNotHasKey('СчетУчетаРасчетовСКонтрагентом_Key', $payload);
                $this->assertArrayNotHasKey('ДоговорКонтрагента_Key', $payload);
                $this->assertSame('Членские взносы', $payload['НазначениеПлатежа']);

                return true;
            }))
            ->willReturn(['Ref_Key' => 'r1', 'Number' => '0000-000003'])
        ;

        $this->repository->expects($this->once())->method('save');

        $this->command->exportSingle($doc);
    }

    public function test_export_single_electric_service_uses_service_keys(): void
    {
        $service = (new ServiceEntity())
            ->setOdataOperation('ПрочееРасчетыСКонтрагентами')
            ->setOdataBasisKey('217cb656-9e50-11f1-8d4a-fa163ec23a57')
            ->setOdataContractKey('c33ef7d8-a170-11f1-8d4a-fa163ec23a57')
            ->setOdataArticleKey('46939064-9e5e-11f1-8d4a-fa163ec23a57')
        ;
        $claim = (new ClaimEntity())->setId(1)->setName('Электроэнергия')->setService($service);
        $tx    = (new TransactionEntity())->setId(10)->setPaymentId(5)->setClaimId(1)->setClaim($claim);

        $doc = (new PaymentOdataDocumentEntity())
            ->setId(2)
            ->setTransactionId(10)
            ->setBasis('electric')
            ->setCost(1000.0)
            ->setOdataStatus(PaymentExportStatusEnum::NONE)
        ;

        $this->transactionService->expects($this->once())
            ->method('getById')
            ->with(10)
            ->willReturn($tx)
        ;
        $this->transactionService->expects($this->once())
            ->method('getByPaymentId')
            ->with(5)
            ->willReturn(new TransactionCollection([$tx]))
        ;

        $this->api->expects($this->once())
            ->method('postDocument')
            ->with(self::ENTITY_SET, $this->callback(function ($payload) {
                $this->assertSame('ПрочееРасчетыСКонтрагентами', $payload['ВидОперации']);
                $this->assertSame('217cb656-9e50-11f1-8d4a-fa163ec23a57', $payload['ОснованиеФинансирования_Key']);
                $this->assertSame('c33ef7d8-a170-11f1-8d4a-fa163ec23a57', $payload['ДоговорКонтрагента_Key']);
                $this->assertSame('46939064-9e5e-11f1-8d4a-fa163ec23a57', $payload['СтатьяДвиженияДенежныхСредств_Key']);
                $this->assertArrayNotHasKey('СчетУчетаРасчетовСКонтрагентом_Key', $payload);
                $this->assertSame('Электроэнергия', $payload['НазначениеПлатежа']);

                return true;
            }))
            ->willReturn(['Ref_Key' => 'r2', 'Number' => '0000-000007'])
        ;

        $this->repository->expects($this->once())->method('save');

        $this->command->exportSingle($doc, $service);
    }

    public function test_export_single_service_without_keys_sets_error(): void
    {
        Queue::fake();

        $service = (new ServiceEntity())->setId(3);
        $claim   = (new ClaimEntity())->setId(2)->setService($service);
        $tx      = (new TransactionEntity())->setId(11)->setPaymentId(5)->setClaimId(2)->setClaim($claim);

        $doc = (new PaymentOdataDocumentEntity())
            ->setId(3)
            ->setTransactionId(11)
            ->setBasis('target')
            ->setCost(300.0)
            ->setOdataStatus(PaymentExportStatusEnum::NONE)
        ;

        $this->api->expects($this->never())->method('postDocument');

        $this->repository->expects($this->once())
            ->method('save')
            ->with($this->callback(fn($d) => $d->getOdataStatus() === PaymentExportStatusEnum::ERROR && $d->getOdataError() !== null))
        ;

        $this->command->exportSingle($doc, $service);

        Queue::assertPushed(\App\Jobs\Billing\NotifyAboutODataExportErrorJob::class);
    }

    public function test_export_single_sets_error_when_config_missing(): void
    {
        Queue::fake();

        Storage::disk('local')->delete('odata-config.json');

        $doc = (new PaymentOdataDocumentEntity())
            ->setId(6)
            ->setPaymentId(5)
            ->setBasis('proceeds')
            ->setCost(500.0)
            ->setOdataStatus(PaymentExportStatusEnum::NONE)
        ;

        $this->api->expects($this->never())->method('postDocument');

        $this->repository->expects($this->once())
            ->method('save')
            ->with($this->callback(fn($d) => $d->getOdataStatus() === PaymentExportStatusEnum::ERROR && $d->getOdataError() !== null))
        ;

        $this->command->exportSingle($doc);

        Queue::assertPushed(\App\Jobs\Billing\NotifyAboutODataExportErrorJob::class);
    }

    public function test_export_single_sets_error_and_dispatches_notification(): void
    {
        Queue::fake();

        $doc = (new PaymentOdataDocumentEntity())
            ->setId(9)
            ->setPaymentId(5)
            ->setBasis('proceeds')
            ->setCost(100.0)
            ->setOdataStatus(PaymentExportStatusEnum::NONE)
        ;

        $payment = (new PaymentEntity())->setId(5)->setName('Прочее');
        $this->paymentService->expects($this->once())->method('getById')->with(5)->willReturn($payment);

        $this->api->expects($this->once())
            ->method('postDocument')
            ->willThrowException(new \RuntimeException('Ошибка соединения'))
        ;

        $this->repository->expects($this->once())
            ->method('save')
            ->with($this->callback(fn($d) => $d->getOdataStatus() === PaymentExportStatusEnum::ERROR && $d->getOdataError() === 'Ошибка соединения'))
        ;

        $this->command->exportSingle($doc);

        Queue::assertPushed(\App\Jobs\Billing\NotifyAboutODataExportErrorJob::class);
    }
}
