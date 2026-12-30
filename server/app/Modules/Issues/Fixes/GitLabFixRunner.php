<?php

declare(strict_types=1);

namespace App\Modules\Issues\Fixes;

use App\Core\Contracts\FixRunner;
use App\Models\Problem;
use App\Modules\Issues\Trackers\GitLabApi;
use App\Modules\Issues\Trackers\TrackerClient;
use App\Modules\Issues\Trackers\WebAddress;

final readonly class GitLabFixRunner implements FixRunner
{
    public function __construct(private TrackerClient $client, private FixContext $context) {}

    public static function key(): string
    {
        return 'gitlab';
    }

    public static function isConfigured(array $config): bool
    {
        return filled($config['fixRef'] ?? null) && filled($config['fixTriggerToken'] ?? null);
    }

    public function propose(array $config, Problem $problem): string
    {
        $values = $this->context->for($problem);
        $response = $this->client->send('POST', GitLabApi::projectUrl($config, 'trigger/pipeline'), [], [
            'token' => $config['fixTriggerToken'],
            'ref' => $config['fixRef'],
            'variables' => [
                'MONITOR_PROBLEM_ID' => $values['id'],
                'MONITOR_PROBLEM_URL' => $values['url'],
                'MONITOR_UNTRUSTED_CONTEXT_BASE64' => $values['context'],
            ],
        ]);

        return WebAddress::from($response->json('web_url'));
    }
}
