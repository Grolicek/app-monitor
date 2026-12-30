<?php

declare(strict_types=1);

namespace Tests\Feature\Issues;

use App\Core\Enums\ProblemKind;
use App\Models\Environment;
use App\Models\IssueConnection;
use App\Models\Problem;
use App\Models\ProblemIssue;
use App\Models\Project;

final class IssueFixtures
{
    public const array GITLAB = [
        'baseUrl' => 'https://git.example.com',
        'project' => 'team/shop',
        'token' => 'gitlab-token',
    ];

    public const array GITHUB = [
        'repository' => 'team/shop',
        'token' => 'github-token',
    ];

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $project
     */
    public static function environment(string $type = 'gitlab', array $config = self::GITLAB, array $project = []): Environment
    {
        $environment = Environment::factory()->for(Project::factory()->state($project))->create();
        IssueConnection::query()->create([
            'project_id' => $environment->project_id,
            'type' => $type,
            'config' => $config,
        ]);

        return $environment;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public static function problem(Environment $environment, array $attributes = []): Problem
    {
        return Problem::factory()->for($environment)->create([
            'kind' => ProblemKind::Exception,
            'title' => 'RuntimeException in checkout',
            'occurrences' => 3,
            'release' => '1.4.0',
            'context' => ['message' => 'The cart is empty', 'exceptionClass' => 'RuntimeException', 'file' => 'app/Cart.php', 'line' => 12],
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public static function issue(Problem $problem, array $attributes = []): ProblemIssue
    {
        return ProblemIssue::query()->create([
            'problem_id' => $problem->id,
            'issue_connection_id' => $problem->environment->project->issueConnection->id,
            'external_id' => '7',
            'url' => 'https://git.example.com/team/shop/-/issues/7',
            'reported_occurrences' => $problem->occurrences,
            ...$attributes,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function gitLabIssue(string $state = 'opened'): array
    {
        return ['iid' => 7, 'web_url' => 'https://git.example.com/team/shop/-/issues/7', 'state' => $state];
    }
}
