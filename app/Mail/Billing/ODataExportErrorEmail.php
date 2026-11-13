<?php declare(strict_types=1);

namespace App\Mail\Billing;

use App\Resources\RouteNames;
use Core\Domains\Billing\Payment\PaymentOdataDocumentEntity;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ODataExportErrorEmail extends Mailable
{
    private const array BASIS_NAMES = [
        'proceeds'   => 'Прочие поступления',
        'membership' => 'Членские взносы',
        'electric'   => 'Электроэнергия',
        'target'     => 'Целевые мероприятия',
    ];

    public function __construct(
        private readonly string $toEmail,
        private readonly PaymentOdataDocumentEntity $document,
    )
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            to: $this->toEmail,
            subject: 'Ошибка выгрузки в 1С',
        );
    }

    public function content(): Content
    {
        $link    = route(RouteNames::ADMIN_NEW_PAYMENT_INDEX);
        $basis   = self::BASIS_NAMES[$this->document->getBasis()] ?? $this->document->getBasis();
        $cost    = number_format($this->document->getCost(), 2, ',', ' ');
        $error   = nl2br((string) $this->document->getOdataError());
        $content = <<<HTML
            <h3>Ошибка выгрузки в 1С</h3>
            <p>Основание: {$basis}<br>
            Сумма: {$cost} руб.</p>
            <p>Ошибка:<br> {$error}</p>
            <p>Повторить выгрузку можно по <a href="{$link}">этой ссылке</a></p>
            HTML;

        return new Content(
            htmlString: "<span>{$content}</span>",
        );
    }
}
