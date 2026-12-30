<?php

declare(strict_types=1);

namespace App\Modules\Account\Http;

use App\Actions\Fortify\PasswordRules;
use App\Core\Languages;
use App\Modules\Account\Actions\InstallFirstWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final readonly class SetupController
{
    public function __construct(private InstallFirstWorkspace $installer) {}

    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($this->installer->isRequired(), 404);

        $input = $request->validate([
            'workspaceName' => ['required', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => PasswordRules::forNewPassword(),
        ], attributes: ['name' => __('fields.name.self')]);

        $user = $this->installer->handle($input['workspaceName'], $input['name'], $input['email'], $input['password'], Languages::bestFor($request->getLanguages()));
        abort_if($user === null, 404);

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return new JsonResponse(null, 204);
    }
}
