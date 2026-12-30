<?php

declare(strict_types=1);

namespace App\Modules\Setup\Http;

use App\Modules\Account\Actions\InstallFirstWorkspace;
use App\Modules\Setup\SetupCode;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the first account for the person who can read the terminal of the host.
 */
final readonly class RequireSetupCode
{
    public const string CODE = 'setup_code_required';

    public function __construct(private InstallFirstWorkspace $installer, private SetupCode $code) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->installer->isRequired(), 404);

        if (! $this->code->isKnownTo($request->session())) {
            return new JsonResponse(['message' => __('Enter the setup code first.'), 'code' => self::CODE], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
