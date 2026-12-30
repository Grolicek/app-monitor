<?php

declare(strict_types=1);

namespace App\Modules\System;

use App\Core\Enums\AccountSource;
use App\Models\User;
use App\Modules\Account\Actions\PasswordLink;
use App\Modules\System\Audit\AuditLog;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Gives an account a password of this server when its directory or its provider does not let the person in.
 */
final class LocalAccess
{
    /**
     * The link is returned and never mailed, because mail may be the part that is broken.
     */
    public function open(User $user): string
    {
        return DB::transaction(function () use ($user): string {
            if ($user->source !== AccountSource::Local) {
                $source = $user->source;
                $user->forceFill([
                    'source' => AccountSource::Local,
                    'password' => Str::random(64),
                    'directory_id' => null,
                    'username' => null,
                    'directory_synced_at' => null,
                    'directory_disabled_at' => null,
                ])->save();
                AuditLog::record('account.changed', $user, ['source' => [$source, AccountSource::Local]]);
            }

            /** @var PasswordBroker $broker */
            $broker = Password::broker();
            $token = $broker->createToken($user);
            DB::table('password_reset_tokens')->where('email', $user->email)->update(['is_handed_out' => true]);

            return PasswordLink::address($user, $token);
        });
    }
}
