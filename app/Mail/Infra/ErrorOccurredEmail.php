<?php declare(strict_types=1);

namespace App\Mail\Infra;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Throwable;

/**
 * Уведомление администратору о необработанной ошибке.
 * Без blade-шаблона: письмо должно собраться, даже когда сломаны представления.
 */
class ErrorOccurredEmail extends Mailable
{
    public function __construct(
        private readonly string    $toEmail,
        private readonly Throwable $error,
        private readonly ?string   $url,
        private readonly ?string   $requestId,
    )
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            to     : $this->toEmail,
            subject: 'Ошибка на сайте: ' . mb_substr($this->error->getMessage(), 0, 80),
        );
    }

    public function content(): Content
    {
        $rows = [
            'Ошибка'  => $this->error->getMessage(),
            'Тип'     => $this->error::class,
            'Место'   => $this->error->getFile() . ':' . $this->error->getLine(),
            'Адрес'   => $this->url ?? '—',
            'Запрос'  => $this->requestId ?? '—',
        ];

        $html = '';
        foreach ($rows as $label => $value) {
            $html .= sprintf('<p><b>%s:</b> %s</p>', $label, e($value));
        }

        return new Content(
            htmlString: $html . '<p>Подробности — в storage/logs/errors. Повторные письма об этой же ошибке приглушены.</p>',
        );
    }
}
