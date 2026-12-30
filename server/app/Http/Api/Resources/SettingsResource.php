<?php

declare(strict_types=1);

namespace App\Http\Api\Resources;

use App\Http\Api\Support\Format;
use App\Http\Api\Support\ModuleConfig;
use App\Models\Channel;
use App\Models\Check;
use App\Models\Export;
use App\Models\IssueConnection;
use App\Models\Workspace;

final readonly class SettingsResource
{
    public function __construct(private ModuleConfig $modules) {}

    /** @return array<string, mixed> */
    public function check(Check $check): array
    {
        return [
            'id' => $check->id,
            'type' => $check->type,
            'name' => $check->name,
            'config' => $this->modules->withoutSecrets(ModuleConfig::CHECKS, $check->type, $check->config),
            'serviceId' => $check->service_id,
            'intervalSeconds' => $check->interval_seconds,
            'isEnabled' => $check->is_enabled,
            'lastStatus' => $check->last_status?->value,
            'lastSummary' => $check->last_summary,
            'lastRunAt' => Format::time($check->last_run_at),
        ];
    }

    /** @return array<string, mixed> */
    public function channel(Channel $channel): array
    {
        return [
            'id' => $channel->id,
            'type' => $channel->type,
            'name' => $channel->name,
            'config' => $this->modules->withoutSecrets(ModuleConfig::CHANNELS, $channel->type, $channel->config),
            'minimumSeverity' => $channel->minimum_severity->value,
            'projectIds' => $channel->project_ids,
            'isEscalation' => $channel->is_escalation,
            'isEnabled' => $channel->is_enabled,
            'lastDeliveredAt' => Format::time($channel->last_delivered_at),
            'lastError' => $channel->last_error,
        ];
    }

    /** @return array<string, mixed> */
    public function issueConnection(IssueConnection $connection): array
    {
        return [
            'type' => $connection->type,
            'config' => $this->modules->withoutSecrets(ModuleConfig::ISSUE_TRACKERS, $connection->type, $connection->config),
            'isEnabled' => $connection->is_enabled,
            'lastError' => $connection->last_error,
        ];
    }

    /** @return array<string, mixed> */
    public function export(Export $export): array
    {
        return [
            'id' => $export->id,
            'type' => $export->type,
            'name' => $export->name,
            'config' => $this->modules->withoutSecrets(ModuleConfig::EXPORTERS, $export->type, $export->config),
            'tokenHint' => $export->token_hint,
            'isEnabled' => $export->is_enabled,
            'summarizedAt' => Format::time($export->summarized_at),
            'lastReadAt' => Format::time($export->last_read_at),
        ];
    }

    /** @return array<string, mixed> */
    public function workspace(Workspace $workspace): array
    {
        return [
            'name' => $workspace->name,
            'locale' => $workspace->locale,
            'timezone' => $workspace->timezone,
            'digestTime' => $workspace->settings['digestTime'] ?? config('monitor.notifications.digest_time'),
        ];
    }
}
