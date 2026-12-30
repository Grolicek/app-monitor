<?php

declare(strict_types=1);

namespace App\Modules\Problems\Channels;

use App\Core\Data\ProblemMessage;
use App\Core\Enums\NotificationReason;
use App\Core\Enums\Severity;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

final class ProblemMail extends Mailable
{
    private const int MAXIMUM_SUBJECT_LENGTH = 150;

    public function __construct(public readonly ProblemMessage $content)
    {
        $this->locale($content->locale);
    }

    public function envelope(): Envelope
    {
        $title = (string) preg_replace('/\s+/u', ' ', $this->content->title);
        $place = $this->content->place;
        $origin = $place === null ? '' : " ({$place['project']}, {$place['environment']})";

        return new Envelope(
            subject: mb_strimwidth($this->label().': '.$title, 0, self::MAXIMUM_SUBJECT_LENGTH, '…').$origin,
        );
    }

    public function headers(): Headers
    {
        return new Headers(text: ['Auto-Submitted' => 'auto-generated']);
    }

    public function content(): Content
    {
        return new Content(
            view: 'problems::mail.message',
            text: 'problems::mail.message-text',
            with: [
                'content' => $this->content,
                'label' => $this->label(),
                'tone' => $this->tone(),
                'productName' => config('monitor.product.name'),
            ],
        );
    }

    private function label(): string
    {
        return __("notifications.reason.{$this->content->reason->value}", locale: $this->content->locale);
    }

    private function tone(): string
    {
        return match (true) {
            $this->content->reason === NotificationReason::Resolved => 'good',
            $this->content->severity === Severity::Critical => 'critical',
            $this->content->severity === Severity::Warning => 'warning',
            default => 'neutral',
        };
    }
}
