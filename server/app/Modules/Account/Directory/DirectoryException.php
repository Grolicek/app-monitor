<?php

declare(strict_types=1);

namespace App\Modules\Account\Directory;

use LdapRecord\LdapRecordException;
use RuntimeException;
use Throwable;

/** The directory gave no usable answer. The message is meant for people and holds no secret. */
final class DirectoryException extends RuntimeException
{
    private const array REFUSED_SIGN_IN = [7, 8, 48, 49];

    public static function because(Throwable $cause, bool $isEncrypted): self
    {
        if ($cause instanceof self) {
            return $cause;
        }

        $error = $cause instanceof LdapRecordException ? $cause->getDetailedError() : null;
        $details = $cause->getMessage().' '.$error?->getDiagnosticMessage();

        $message = match (true) {
            stripos($details, 'certificate') !== false => __('The certificate of the directory server is not trusted or names a different server.'),
            stripos($details, 'search filter') !== false => __('The filter for people is not valid.'),
            in_array($error?->getErrorCode(), self::REFUSED_SIGN_IN, true) => __('The directory refused the user name or the password of this server.'),
            $isEncrypted => __('The directory does not answer, or its certificate is not trusted.'),
            default => __('The directory does not answer.'),
        };

        return new self($message, previous: $cause);
    }

    public static function misconfigured(string $message): self
    {
        return new self($message);
    }
}
