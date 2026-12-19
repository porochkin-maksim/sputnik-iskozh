<?php declare(strict_types=1);

namespace Tests\Unit\App\Billing\Reconciliation;

use App\Mail\Billing\BillingReconcileFailureEmail;
use Core\App\Billing\Reconciliation\NotifyAboutBillingReconcileFailureCommand;
use Core\Domains\Access\PermissionEnum;
use Core\Domains\Access\RoleService;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class NotifyAboutBillingReconcileFailureCommandTest extends TestCase
{
    private RoleService                               $roleService;
    private Mailer                                    $mailer;
    private NotifyAboutBillingReconcileFailureCommand $command;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('mail.emails.admin', 'admin@snt.ru');

        $this->roleService = $this->createMock(RoleService::class);
        $this->mailer      = $this->createMock(Mailer::class);

        $this->command = new NotifyAboutBillingReconcileFailureCommand(
            $this->roleService,
            $this->mailer,
        );
    }

    public function test_execute_sends_notifications_without_duplicates(): void
    {
        $this->travelTo(Carbon::parse('2026-12-19 04:15:00'));

        $this->roleService->expects($this->once())
            ->method('getEmailsByPermissions')
            ->with(PermissionEnum::PAYMENTS_EDIT)
            ->willReturn(['admin@snt.ru', 'moderator@test.com'])
        ;

        $sent = [];
        $this->mailer->expects($this->exactly(2))
            ->method('send')
            ->willReturnCallback(static function (BillingReconcileFailureEmail $mail) use (&$sent): void {
                $sent[] = $mail;
            })
        ;

        $this->command->execute();

        $this->assertCount(2, $sent);
        $this->assertTrue($sent[0]->hasTo('admin@snt.ru'));
        $this->assertTrue($sent[1]->hasTo('moderator@test.com'));
        $this->assertSame('Сбой ежедневной сверки биллинга', $sent[0]->envelope()->subject);

        $html = $sent[0]->render();
        $this->assertStringContainsString('19.12.2026 04:15', $html);
        $this->assertStringContainsString('billing-reconcile', $html);
        $this->assertStringContainsString('billing:reconcile', $html);
    }
}
