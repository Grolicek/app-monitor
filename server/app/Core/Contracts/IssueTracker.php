<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use App\Core\Data\IssueReference;

interface IssueTracker
{
    public static function key(): string;

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array;

    /**
     * @param  array<string, mixed>  $config
     */
    public function create(array $config, string $title, string $body): IssueReference;

    /**
     * @param  array<string, mixed>  $config
     */
    public function comment(array $config, string $externalId, string $body): void;

    /**
     * @param  array<string, mixed>  $config
     */
    public function reopen(array $config, string $externalId): void;

    /**
     * @param  array<string, mixed>  $config
     */
    public function find(array $config, string $externalId): ?IssueReference;
}
