<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use App\Core\Data\ProblemMessage;

interface Channel
{
    public static function key(): string;

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array;

    /**
     * Deliver the message or throw when the receiver refuses it.
     *
     * @param  array<string, mixed>  $config
     */
    public function send(array $config, ProblemMessage $message): void;
}
