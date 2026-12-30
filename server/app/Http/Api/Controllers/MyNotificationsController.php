<?php

declare(strict_types=1);

namespace App\Http\Api\Controllers;

use App\Http\Api\Resources\AccountResource;
use App\Http\Api\Support\Access;
use App\Http\Api\Support\Answer;
use App\Http\Api\Support\NotificationRules;
use App\Models\Membership;
use App\Models\Workspace;
use App\Modules\Account\Actions\MemberManager;
use App\Modules\Account\Support\MailDelivery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class MyNotificationsController
{
    public function __construct(private MemberManager $members) {}

    public function show(Workspace $workspace, Access $access): JsonResponse
    {
        return $this->answer($access->membership);
    }

    public function update(Request $request, Workspace $workspace, Access $access): JsonResponse
    {
        $input = $request->validate(NotificationRules::under());
        $this->members->changeOwnNotifications($access->membership, NotificationRules::typed($input));

        return $this->answer($access->membership);
    }

    private function answer(Membership $membership): JsonResponse
    {
        return Answer::record([
            ...AccountResource::notifications($membership),
            'email' => $membership->user->email,
            'isMailReady' => MailDelivery::isConfigured(),
        ]);
    }
}
