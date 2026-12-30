<?php

declare(strict_types=1);

namespace App\Modules\Mail;

use App\Modules\Mail\Graph\GraphFailure;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Exception\ExceptionInterface as MimeException;
use Throwable;

/** Explains a failed message to people without repeating what a server or a library said. */
final class MailFailureText
{
    private const array SIGN_IN_CODES = [534, 535];

    public static function of(Throwable $failure): string
    {
        return match (true) {
            $failure instanceof GraphFailure => $failure->getMessage(),
            $failure instanceof TransportExceptionInterface && in_array($failure->getCode(), self::SIGN_IN_CODES, true) => __('The mail server refused the user name or the password.'),
            $failure instanceof TransportExceptionInterface && $failure->getCode() > 0 => __('The mail server refused the message with code :code.', ['code' => $failure->getCode()]),
            $failure instanceof TransportExceptionInterface => __('The mail server could not be reached.'),
            $failure instanceof MimeException => __('The list of recipients holds an invalid address.'),
            default => __('Mail failed with :reason.', ['reason' => class_basename($failure)]),
        };
    }
}
