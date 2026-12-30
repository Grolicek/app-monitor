<?php

declare(strict_types=1);

namespace App\Modules\Setup\Http;

use App\Http\Api\Support\Answer;
use App\Modules\Account\Actions\InstallFirstWorkspace;
use App\Modules\Setup\Hints\HostCommands;
use App\Modules\Setup\SetupCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final readonly class SetupCodeController
{
    public function __construct(private InstallFirstWorkspace $installer, private SetupCode $code, private HostCommands $commands) {}

    public function show(Request $request): JsonResponse
    {
        $isRequired = $this->installer->isRequired();

        return Answer::record([
            'isRequired' => $isRequired,
            'needsCode' => $isRequired && ! $this->code->isKnownTo($request->session()),
            'isCodeReady' => $isRequired && $this->code->isReady(),
            'command' => $isRequired ? $this->commands->setupLink() : null,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($this->installer->isRequired(), 404);
        $command = $this->commands->setupLink();

        if (! $this->code->isReady()) {
            throw ValidationException::withMessages(['code' => __('This server has no setup code yet. Run :command on the host.', ['command' => $command])]);
        }

        $code = $request->input('code');

        if (! is_string($code) || trim($code) === '') {
            throw ValidationException::withMessages(['code' => __('Enter the setup code')]);
        }

        if (! $this->code->accept($request->session(), trim($code))) {
            throw ValidationException::withMessages(['code' => __('This is not the setup code of this server. Run :command on the host for a new link.', ['command' => $command])]);
        }

        return Answer::none();
    }
}
