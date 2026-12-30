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
    public static function of(Throwable $failure): string
    {
        return match (true) {
            $failure instanceof GraphFailure => $failure->getMessage(),
            $failure instanceof TransportExceptionInterface && $failure->getCode() > 0 => __('The mail server refused the message with code :code.', ['code' => $failure->getCode()]),
            $failure instanceof TransportExceptionInterface => __('The mail server could not be reached.'),
            $failure instanceof MimeException => __('The list of recipients holds an invalid address.'),
            default => __('Mail failed with :reason.', ['reason' => class_basename($failure)]),
        };
    }
}
