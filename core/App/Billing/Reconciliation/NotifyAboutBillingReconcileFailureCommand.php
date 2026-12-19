<?php declare(strict_types=1);

namespace Core\App\Billing\Reconciliation;

use App\Mail\Billing\BillingReconcileFailureEmail;
use Core\Domains\Access\PermissionEnum;
use Core\Domains\Access\RoleService;
use Illuminate\Contracts\Mail\Mailer;

readonly class NotifyAboutBillingReconcileFailureCommand
{
    public function __construct(
        private RoleService $roleService,
        private Mailer      $mailer,
    )
    {
    }

    public function execute(): void
    {
        $emails = array_unique(array_merge(
            $this->roleService->getEmailsByPermissions(PermissionEnum::PAYMENTS_EDIT),
            [config('mail.emails.admin')],
        ));
        $failedAt = now()->format('d.m.Y H:i');

        foreach ($emails as $email) {
            $this->mailer->send(new BillingReconcileFailureEmail($email, $failedAt));
        }
    }
}
