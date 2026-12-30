<?php

declare(strict_types=1);

namespace App\Modules\Export\Zabbix;

use App\Core\Contracts\DescribesFields;
use App\Core\Contracts\Exporter;
use App\Models\Export;

final readonly class ZabbixExporter implements DescribesFields, Exporter
{
    public const string ITEM_KEY = 'monitor.summary';

    private const int DEFAULT_PORT = 10051;

    public function __construct(private SummaryBuilder $builder, private ZabbixSender $sender) {}

    public static function key(): string
    {
        return 'zabbix';
    }

    public static function rules(): array
    {
        return [
            'projectIds' => ['nullable', 'array', 'max:500'],
            'projectIds.*' => ['integer'],
            'environmentIds' => ['nullable', 'array', 'max:500'],
            'environmentIds.*' => ['integer'],
            'includeServices' => ['nullable', 'boolean'],
            'includeQueues' => ['nullable', 'boolean'],
            'includeRequests' => ['nullable', 'boolean'],
            'pushHost' => ['nullable', 'string', 'max:253', 'regex:/^[a-z0-9.:\-]+$/i'],
            'pushPort' => ['nullable', 'integer', 'between:1,65535'],
            'pushHostName' => ['nullable', 'required_with:pushHost', 'string', 'max:128'],
        ];
    }

    public static function fields(): array
    {
        return [
            'projectIds' => ['type' => 'project_list'],
            'environmentIds' => ['type' => 'environment_list'],
            'includeServices' => ['default' => true],
            'includeQueues' => ['default' => true],
            'includeRequests' => ['default' => true],
            'pushPort' => ['default' => self::DEFAULT_PORT],
        ];
    }

    public function summarize(Export $export): array
    {
        return $this->builder->build($export);
    }

    public function push(Export $export, array $summary): void
    {
        $receiver = (string) ($export->config['pushHost'] ?? '');

        if ($receiver === '') {
            return;
        }

        $this->sender->send(
            $receiver,
            (int) ($export->config['pushPort'] ?? self::DEFAULT_PORT),
            (string) ($export->config['pushHostName'] ?? ''),
            self::ITEM_KEY,
            json_encode($summary, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );
    }
}
