<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * One page of settings for the whole installation. Its values win over the configuration of the server.
 */
interface SystemSection
{
    public static function key(): string;

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array;

    /**
     * The configuration path behind each field. A field with another shape there belongs to ConvertsSettings.
     *
     * @return array<string, string>
     */
    public static function configPaths(): array;
}
