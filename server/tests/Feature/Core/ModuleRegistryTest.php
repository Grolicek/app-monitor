<?php

declare(strict_types=1);

use App\Core\Contracts\Channel;
use App\Core\Data\ProblemMessage;
use App\Core\ModuleRegistry;

final class RecordingChannel implements Channel
{
    public static function key(): string
    {
        return 'recording';
    }

    public static function rules(): array
    {
        return [];
    }

    public function send(array $config, ProblemMessage $message): void {}
}

it('resolves a registered module by its key', function () {
    $registry = app(ModuleRegistry::class);
    $registry->register(Channel::class, RecordingChannel::class);

    expect($registry->get(Channel::class, 'recording'))->toBeInstanceOf(RecordingChannel::class);
});

it('refuses a class that does not implement the contract', function () {
    app(ModuleRegistry::class)->register(Channel::class, stdClass::class);
})->throws(InvalidArgumentException::class);
