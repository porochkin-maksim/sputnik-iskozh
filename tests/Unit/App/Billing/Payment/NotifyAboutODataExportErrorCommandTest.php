<?php declare(strict_types=1);

namespace Tests\Unit\App\Billing\Payment;

use App\Mail\Billing\ODataExportErrorEmail;
use Core\App\Billing\Payment\NotifyAboutODataExportErrorCommand;
use Core\Domains\Access\PermissionEnum;
use Core\Domains\Access\RoleService;
use Core\Domains\Billing\Payment\PaymentExportStatusEnum;
use Core\Domains\Billing\Payment\PaymentOdataDocumentEntity;
use Core\Domains\Billing\Payment\PaymentOdataDocumentRepositoryInterface;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class NotifyAboutODataExportErrorCommandTest extends TestCase
{
    private PaymentOdataDocumentRepositoryInterface $repository;
    private RoleService                             $roleService;
    private Mailer                                  $mailer;
    private NotifyAboutODataExportErrorCommand      $command;

    protected function setUp(): void
    {
        parent::setUp();
        Config::shouldReceive('get')
            ->with('mail.emails.admin', null)
            ->andReturn('admin@snt.ru')
        ;

        $this->repository = $this->createMock(PaymentOdataDocumentRepositoryInterface::class);
        $this->roleService = $this->createMock(RoleService::class);
        $this->mailer      = $this->createMock(Mailer::class);

        $this->command = new NotifyAboutODataExportErrorCommand(
            $this->repository,
            $this->roleService,
            $this->mailer,
        );
    }

    protected function tearDown(): void
    {
        Config::clearResolvedInstances();
        parent::tearDown();
    }

    public function test_execute_sends_notifications(): void
    {
        $document = (new PaymentOdataDocumentEntity())
            ->setId(10)
            ->setBasis('electric')
            ->setCost(1500.0)
            ->setOdataStatus(PaymentExportStatusEnum::ERROR)
            ->setOdataError('Ошибка соединения')
        ;

        $this->repository->expects($this->once())
            ->method('getById')
            ->with(10)
            ->willReturn($document)
        ;

        $this->roleService->expects($this->once())
            ->method('getEmailsByPermissions')
            ->with(PermissionEnum::PAYMENTS_EDIT)
            ->willReturn(['admin@test.com', 'moderator@test.com'])
        ;

        $this->mailer->expects($this->exactly(3))
            ->method('send')
            ->with($this->isInstanceOf(ODataExportErrorEmail::class))
        ;

        $this->command->execute(10);
    }

    public function test_execute_returns_early_when_document_not_found(): void
    {
        $this->repository->expects($this->once())
            ->method('getById')
            ->with(999)
            ->willReturn(null)
        ;

        $this->roleService->expects($this->never())->method('getEmailsByPermissions');
        $this->mailer->expects($this->never())->method('send');

        $this->command->execute(999);
    }
}
