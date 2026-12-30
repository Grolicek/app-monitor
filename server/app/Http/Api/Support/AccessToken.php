<?php

declare(strict_types=1);

namespace App\Http\Api\Support;

use App\Models\Environment;
use Illuminate\Support\Str;

/**
 * A new secret of an environment or an export. Only the hash and a hint are stored.
 */
final readonly class AccessToken
{
    private const int LENGTH = 48;

    private const int HINT_LENGTH = 4;

    private function __construct(public string $plain) {}

    public static function generate(): self
    {
        return new self(Str::random(self::LENGTH));
    }

    /** @return array{token_hash: string, token_hint: string} */
    public function columns(): array
    {
        return [
            'token_hash' => Environment::hashToken($this->plain),
            'token_hint' => substr($this->plain, -self::HINT_LENGTH),
        ];
    }
}
