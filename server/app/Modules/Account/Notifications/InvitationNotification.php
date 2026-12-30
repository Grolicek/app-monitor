<?php

declare(strict_types=1);

namespace App\Modules\Account\Notifications;

use App\Modules\Account\Actions\AccountLinks;
use App\Modules\Account\Support\MailText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

final class InvitationNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        #[SensitiveParameter] public readonly string $url,
        public readonly string $workspaceName,
        public readonly string $inviterName,
        public readonly bool $hasAccount,
        public readonly bool $usesProvider = false,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Invitation to :workspace', ['workspace' => MailText::name($this->workspaceName)]))
            ->line(__(':name invites you to the workspace :workspace.', [
                'name' => MailText::name($this->inviterName),
                'workspace' => MailText::name($this->workspaceName),
            ]))
            ->line(match (true) {
                $this->hasAccount => __('Sign in with your account to accept.'),
                $this->usesProvider => __('Sign in with :label to accept.', ['label' => MailText::name((string) config('services.oidc.label'))]),
                default => __('Choose a password to create your account.'),
            })
            ->action(__('Open invitation'), $this->url)
            ->line(__('The link works once and for :count days. Do not pass it on.', ['count' => AccountLinks::INVITATION_DAYS]))
            ->line(__('If you did not expect this, you can ignore this message.'));
    }
}
