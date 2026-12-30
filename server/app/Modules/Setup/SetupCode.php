<?php

declare(strict_types=1);

namespace App\Modules\Setup;

use App\Models\SetupState;
use Illuminate\Contracts\Session\Session;
use SensitiveParameter;

/**
 * The code from the terminal of the host. It proves that the person who opens the setup runs the server.
 */
final class SetupCode
{
    private const string SESSION_KEY = 'setup.code';

    private const string SHAPE = '/^[A-Za-z0-9_-]{32,200}$/D';

    private const int BYTES = 32;

    public function isReady(): bool
    {
        return $this->expectedDigest() !== null;
    }

    public function accept(Session $session, #[SensitiveParameter] string $code): bool
    {
        $expected = $this->expectedDigest();

        if ($expected === null || ! hash_equals($expected, $this->digest($code))) {
            return false;
        }

        $session->regenerate(destroy: true);
        $session->put(self::SESSION_KEY, $expected);

        return true;
    }

    /**
     * A new code makes every session that knew the one before start again.
     */
    public function isKnownTo(Session $session): bool
    {
        $expected = $this->expectedDigest();

        return $expected !== null && hash_equals($expected, (string) $session->get(self::SESSION_KEY));
    }

    public function forget(Session $session): void
    {
        $session->forget(self::SESSION_KEY);
        SetupState::query()->whereNotNull('code_digest')->update(['code_digest' => null]);
    }

    /**
     * The code of the installer when there is one, otherwise a fresh code of which only the digest is stored.
     */
    public function issue(): string
    {
        $code = $this->codeOfInstaller();

        if ($code !== null) {
            return $code;
        }

        $code = rtrim(strtr(base64_encode(random_bytes(self::BYTES)), '+/', '-_'), '=');
        SetupState::query()->sole()->update(['code_digest' => $this->digest($code)]);

        return $code;
    }

    private function expectedDigest(): ?string
    {
        $code = $this->codeOfInstaller();

        return $code === null ? SetupState::query()->sole()->code_digest : $this->digest($code);
    }

    /**
     * A short code could be guessed, so it counts as none.
     */
    private function codeOfInstaller(): ?string
    {
        $code = config('monitor.setup.code');

        return is_string($code) && preg_match(self::SHAPE, $code) === 1 ? $code : null;
    }

    private function digest(#[SensitiveParameter] string $code): string
    {
        return hash('sha256', $code);
    }
}
