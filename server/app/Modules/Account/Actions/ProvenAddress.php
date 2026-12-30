<?php

declare(strict_types=1);

namespace App\Modules\Account\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Records that a person controls the address of an account. */
final class ProvenAddress
{
    /**
     * An account nobody has used yet also accepts its invitations, because only the invited person can be here.
     */
    public function record(User $user): void
    {
        DB::transaction(function () use ($user): void {
            if ($user->isPending()) {
                $user->memberships()->update(['invited_at' => null]);
            }

            $user->forceFill([
                'invited_at' => null,
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();
        });
    }
}
