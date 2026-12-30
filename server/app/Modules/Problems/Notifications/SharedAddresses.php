<?php

declare(strict_types=1);

namespace App\Modules\Problems\Notifications;

use App\Models\Channel;
use App\Models\Membership;
use App\Modules\Problems\Channels\MailChannel;
use Illuminate\Support\Collection;

/**
 * Tells whether a mail channel already writes to the address of a member.
 */
final class SharedAddresses
{
    /**
     * @param  Collection<int, Channel>  $channels
     */
    public static function reach(Collection $channels, Membership $member): bool
    {
        return $channels->contains(fn (Channel $channel): bool => in_array(mb_strtolower($member->user->email), self::of($channel), true));
    }

    /**
     * @return list<string>
     */
    public static function of(Channel $channel): array
    {
        if ($channel->type !== MailChannel::key()) {
            return [];
        }

        return array_values(array_map(mb_strtolower(...), array_filter((array) ($channel->config['addresses'] ?? []), is_string(...))));
    }
}
