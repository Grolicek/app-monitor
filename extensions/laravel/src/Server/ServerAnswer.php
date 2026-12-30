<?php

declare(strict_types=1);

namespace Monitor\Laravel\Server;

enum ServerAnswer
{
    case Accepted;
    case WrongAddress;
    case Unreachable;
    case WrongToken;
    case TooManyRequests;
    case Failing;
    case NotTheMonitor;

    public function isTemporary(): bool
    {
        return in_array($this, [self::Unreachable, self::TooManyRequests, self::Failing], true);
    }

    public function explanation(): string
    {
        return match ($this) {
            self::Accepted => 'The monitor answers and accepts the token.',
            self::WrongAddress => 'MONITOR_URL is not a web address. It looks like https://monitor.example.com.',
            self::Unreachable => 'The monitor cannot be reached. Check MONITOR_URL, the firewall and the certificate.',
            self::WrongToken => 'The monitor refuses the token. Copy the token of this environment into MONITOR_TOKEN again.',
            self::TooManyRequests => 'The monitor receives too many requests with this token. Try again in a minute.',
            self::Failing => 'The monitor answers with an error. Look into its own log.',
            self::NotTheMonitor => 'Something else answers at MONITOR_URL. Check the address.',
        };
    }
}
