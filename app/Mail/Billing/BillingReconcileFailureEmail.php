<?php declare(strict_types=1);

namespace App\Mail\Billing;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class BillingReconcileFailureEmail extends Mailable
{
    public function __construct(
        private readonly string $toEmail,
        private readonly string $failedAt,
    )
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            to: $this->toEmail,
            subject: 'Сбой ежедневной сверки биллинга',
        );
    }

    public function content(): Content
    {
        $content = <<<HTML
            <h3>Сбой ежедневной сверки биллинга</h3>
            <p>Сверка от {$this->failedAt} завершилась с расхождениями или ошибкой.</p>
            <p>Проверьте журнал задания <code>billing-reconcile</code> и запустите <code>billing:reconcile</code> повторно.</p>
            HTML;

        return new Content(
            htmlString: "<span>{$content}</span>",
        );
    }
}
