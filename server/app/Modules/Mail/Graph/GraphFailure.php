<?php

declare(strict_types=1);

namespace App\Modules\Mail\Graph;

use Symfony\Component\Mailer\Exception\TransportException;

/** Its message is shown to people and therefore holds no secret, no token and no assertion. */
final class GraphFailure extends TransportException
{
    /**
     * @param  list<string>  $names
     */
    public static function incomplete(array $names): self
    {
        return new self(__('Mail through Microsoft Graph is not set up completely. Check :names.', ['names' => implode(', ', $names)]));
    }

    public static function certificateUnreadable(): self
    {
        return new self(__('The certificate for Microsoft Graph or its key cannot be read. Check the file, the key and the passphrase.'));
    }

    public static function certificateExpired(): self
    {
        return new self(__('The certificate for Microsoft Graph has expired.'));
    }

    public static function certificateNotYetValid(): self
    {
        return new self(__('The certificate for Microsoft Graph is not valid yet.'));
    }

    public static function unreachable(): self
    {
        return new self(__('Microsoft did not answer in time.'));
    }

    public static function unavailable(): self
    {
        return new self(__('The service of Microsoft is not available at the moment.'));
    }

    public static function throttled(): self
    {
        return new self(__('Microsoft limits the number of requests at the moment.'));
    }

    public static function tooLarge(): self
    {
        return new self(__('The message is larger than Microsoft Graph accepts, which is 4 MB with all attachments.'));
    }

    /**
     * @param  int|null  $code  the number after AADSTS
     */
    public static function signInRefused(?int $code): self
    {
        return new self(match ($code) {
            90002, 900023 => __('Microsoft does not know the tenant.'),
            700016, 7000229 => __('Microsoft does not know the app in this tenant. Check the client ID.'),
            7000215 => __('Microsoft refused the client secret. Use its value, not its ID.'),
            7000222 => __('The client secret has expired.'),
            700027 => __('Microsoft refused the certificate. Upload the same certificate to the app registration.'),
            700024 => __('Microsoft refused the sign in because of its time. Check the clock of the server.'),
            null => __('Microsoft refused the sign in.'),
            default => __('Microsoft refused the sign in with code :code.', ['code' => "AADSTS{$code}"]),
        });
    }

    public static function tokenRefused(): self
    {
        return new self(__('Microsoft Graph refused the token of the app. Check the tenant and the permission Mail.Send.'));
    }

    public static function permissionMissing(): self
    {
        return new self(__('The app may not send from this mailbox. It needs the application permission Mail.Send with admin consent, or a role in Exchange that includes the mailbox.'));
    }

    public static function mailboxMissing(): self
    {
        return new self(__('Microsoft did not find the mailbox that sends the messages.'));
    }

    public static function senderRefused(): self
    {
        return new self(__('The mailbox may not send with this sender address. Use the address of the mailbox as MAIL_FROM_ADDRESS.'));
    }

    public static function recipientsRefused(): self
    {
        return new self(__('The list of recipients holds an invalid address.'));
    }

    public static function refused(int $status): self
    {
        return new self(__('Microsoft Graph refused the message with status :status.', ['status' => $status]));
    }
}
