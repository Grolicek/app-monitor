<?php

declare(strict_types=1);

namespace App\Modules\Problems\Channels;

use App\Core\Contracts\Channel;
use App\Core\Contracts\DescribesFields;
use App\Core\Data\ProblemMessage;
use Illuminate\Contracts\Mail\Factory;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Exception\ExceptionInterface as MimeException;

final readonly class MailChannel implements Channel, DescribesFields
{
    public function __construct(private Factory $mail) {}

    public static function key(): string
    {
        return 'mail';
    }

    public static function rules(): array
    {
        return [
            'addresses' => ['required', 'array', 'min:1', 'max:50'],
            'addresses.*' => ['required', 'string', 'email:rfc', 'max:254', 'distinct:ignore_case'],
        ];
    }

    public static function fields(): array
    {
        return [
            'addresses' => ['type' => 'email_list'],
        ];
    }

    public function send(array $config, ProblemMessage $message): void
    {
        try {
            $this->mail->mailer()->to($config['addresses'])->send(new ProblemMail($message));
        } catch (TransportExceptionInterface $exception) {
            $code = $exception->getCode();

            throw new DeliveryFailed($code > 0
                ? __('The mail server refused the message with code :code.', ['code' => $code])
                : __('The mail server could not be reached.'));
        } catch (MimeException) {
            throw new DeliveryFailed(__('The list of recipients holds an invalid address.'));
        }
    }
}
