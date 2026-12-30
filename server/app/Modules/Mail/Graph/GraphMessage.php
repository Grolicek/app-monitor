<?php

declare(strict_types=1);

namespace App\Modules\Mail\Graph;

use LogicException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Header\HeaderInterface;
use Symfony\Component\Mime\Header\UnstructuredHeader;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\MessageConverter;
use Symfony\Component\Mime\Part\DataPart;

/**
 * Graph takes MIME whole but then always keeps a copy in Sent Items. Only JSON can leave the copy out, and Exchange
 * then writes the text alternative of an HTML message itself.
 */
final readonly class GraphMessage
{
    private const int MAXIMUM_CUSTOM_HEADERS = 5;

    private const string INTERNET_HEADERS = '{00020386-0000-0000-C000-000000000046}';

    private const array HEADERS_WITH_OWN_FIELD = [
        'from', 'to', 'cc', 'bcc', 'reply-to', 'sender', 'return-path', 'subject', 'date', 'message-id', 'mime-version', 'x-priority',
    ];

    private function __construct(public string $contentType, public string $body) {}

    public static function from(SentMessage $message, bool $savesToSentItems): self
    {
        $original = $message->getOriginalMessage();

        if (! $original instanceof Message) {
            throw new LogicException('Microsoft Graph needs a message with headers and a body.');
        }

        $email = MessageConverter::toEmail($original);
        $hiddenRecipients = self::hiddenRecipients($email, $message->getEnvelope()->getRecipients());

        return $savesToSentItems
            ? new self('text/plain', base64_encode(self::mime($email, $hiddenRecipients)))
            : new self('application/json', self::json($email, $hiddenRecipients));
    }

    /**
     * Graph knows no envelope, so a recipient that no visible header names has to travel as bcc.
     *
     * @param  array<Address>  $recipients
     * @return list<Address>
     */
    private static function hiddenRecipients(Email $email, array $recipients): array
    {
        $known = [];

        foreach ([...$email->getTo(), ...$email->getCc()] as $address) {
            $known[mb_strtolower($address->getAddress())] = true;
        }

        $hidden = [];

        foreach ([...$email->getBcc(), ...$recipients] as $address) {
            $key = mb_strtolower($address->getAddress());

            if (! isset($known[$key])) {
                $known[$key] = true;
                $hidden[] = $address;
            }
        }

        return $hidden;
    }

    /**
     * @param  list<Address>  $hiddenRecipients
     */
    private static function mime(Email $email, array $hiddenRecipients): string
    {
        $headers = $email->getPreparedHeaders();

        if ($hiddenRecipients !== []) {
            $headers->addMailboxListHeader('Bcc', $hiddenRecipients);
        }

        return $headers->toString().$email->getBody()->toString();
    }

    /**
     * @param  list<Address>  $hiddenRecipients
     */
    private static function json(Email $email, array $hiddenRecipients): string
    {
        $html = self::text($email->getHtmlBody());

        return json_encode([
            'message' => array_filter([
                'subject' => (string) $email->getSubject(),
                'body' => [
                    'contentType' => $html === '' ? 'Text' : 'HTML',
                    'content' => $html === '' ? self::text($email->getTextBody()) : $html,
                ],
                'from' => self::recipients($email->getFrom())[0] ?? null,
                'toRecipients' => self::recipients($email->getTo()),
                'ccRecipients' => self::recipients($email->getCc()),
                'bccRecipients' => self::recipients($hiddenRecipients),
                'replyTo' => self::recipients($email->getReplyTo()),
                'importance' => match (true) {
                    $email->getPriority() < Email::PRIORITY_NORMAL => 'high',
                    $email->getPriority() > Email::PRIORITY_NORMAL => 'low',
                    default => null,
                },
                'attachments' => array_map(
                    fn (DataPart $part): array => self::attachment($part, $html),
                    array_values($email->getAttachments()),
                ),
                ...self::headers($email),
            ], fn (mixed $value): bool => $value !== null && $value !== []),
            'saveToSentItems' => false,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * @param  array<Address>  $addresses
     * @return list<array{emailAddress: array{address: string, name?: string}}>
     */
    private static function recipients(array $addresses): array
    {
        return array_map(fn (Address $address): array => [
            'emailAddress' => [
                'address' => $address->getAddress(),
                ...($address->getName() === '' ? [] : ['name' => $address->getName()]),
            ],
        ], array_values($addresses));
    }

    /**
     * @return array<string, mixed>
     */
    private static function attachment(DataPart $part, string $html): array
    {
        $reference = self::reference($part, $html);

        return [
            '@odata.type' => '#microsoft.graph.fileAttachment',
            'name' => $part->getFilename() ?? $part->getName() ?? 'attachment',
            'contentType' => $part->getContentType(),
            'contentBytes' => base64_encode($part->getBody()),
            ...($reference === null ? [] : ['isInline' => true, 'contentId' => $reference]),
        ];
    }

    /**
     * An image belongs into the text when the HTML names it, either by its content ID or by its name.
     */
    private static function reference(DataPart $part, string $html): ?string
    {
        $candidates = [$part->hasContentId() ? $part->getContentId() : null, $part->getName(), $part->getFilename()];

        foreach (array_filter($candidates, filled(...)) as $candidate) {
            if (preg_match('/cid:'.preg_quote($candidate, '/').'(?=["\'\s>)])/', $html) === 1) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Graph accepts only five headers and only with the prefix X. Exchange takes the others as named properties.
     *
     * @return array<string, list<array<string, string>>>
     */
    private static function headers(Email $email): array
    {
        $custom = [];
        $properties = [];

        foreach ($email->getHeaders()->all() as $header) {
            $name = $header->getName();

            if (in_array(strtolower($name), self::HEADERS_WITH_OWN_FIELD, true) || str_starts_with(strtolower($name), 'content-')) {
                continue;
            }

            if (str_starts_with(strtolower($name), 'x-') && count($custom) < self::MAXIMUM_CUSTOM_HEADERS) {
                $custom[] = ['name' => $name, 'value' => self::valueOf($header)];
            } else {
                $properties[] = ['id' => 'String '.self::INTERNET_HEADERS." Name {$name}", 'value' => self::valueOf($header)];
            }
        }

        return ['internetMessageHeaders' => $custom, 'singleValueExtendedProperties' => $properties];
    }

    private static function valueOf(HeaderInterface $header): string
    {
        return $header instanceof UnstructuredHeader ? $header->getValue() : $header->getBodyAsString();
    }

    /**
     * @param  resource|string|null  $content
     */
    private static function text(mixed $content): string
    {
        return is_resource($content) ? (string) stream_get_contents($content, offset: 0) : (string) $content;
    }
}
