<?php

declare(strict_types=1);

namespace App\Modules\Issues\Fixes;

use App\Core\Contracts\FixRunner;
use App\Models\Problem;
use App\Modules\Issues\Trackers\GitHubApi;
use App\Modules\Issues\Trackers\TrackerClient;

final readonly class GitHubFixRunner implements FixRunner
{
    public function __construct(private TrackerClient $client, private FixContext $context) {}

    public static function key(): string
    {
        return 'github';
    }

    public static function isConfigured(array $config): bool
    {
        return filled($config['fixRef'] ?? null) && filled($config['fixWorkflow'] ?? null);
    }

    public function propose(array $config, Problem $problem): string
    {
        $values = $this->context->for($problem);
        $workflow = rawurlencode((string) $config['fixWorkflow']);

        $this->client->send('POST', GitHubApi::repositoryUrl($config, "actions/workflows/{$workflow}/dispatches"), GitHubApi::headers($config), [
            'ref' => $config['fixRef'],
            'inputs' => [
                'problem_id' => $values['id'],
                'problem_url' => $values['url'],
                'untrusted_context_base64' => $values['context'],
            ],
        ]);

        return GitHubApi::webUrl($config, "actions/workflows/{$workflow}");
    }
}
