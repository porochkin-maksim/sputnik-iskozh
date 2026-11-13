<?php declare(strict_types=1);

namespace Core\App\Billing\Payment;

use App\Mail\Billing\ODataExportErrorEmail;
use Core\Domains\Access\PermissionEnum;
use Core\Domains\Access\RoleService;
use Core\Domains\Billing\Payment\PaymentOdataDocumentRepositoryInterface;
use Illuminate\Contracts\Mail\Mailer;

readonly class NotifyAboutODataExportErrorCommand
{
    public function __construct(
        private PaymentOdataDocumentRepositoryInterface $repository,
        private RoleService                             $roleService,
        private Mailer                                  $mailer,
    )
    {
    }

    public function execute(int $documentId): void
    {
        $document = $this->repository->getById($documentId);
        if ($document === null) {
            return;
        }

        $emails = array_unique(array_merge(
            $this->roleService->getEmailsByPermissions(PermissionEnum::PAYMENTS_EDIT),
            [config('mail.emails.admin')],
        ));

        foreach ($emails as $email) {
            $this->mailer->send(new ODataExportErrorEmail($email, $document));
        }
    }
}
