<?php

declare(strict_types=1);

namespace App\Modules\Setup;

use App\Http\Api\Support\Format;
use App\Models\SetupState;
use App\Modules\Setup\Steps\AdministratorStep;
use App\Modules\Setup\Steps\ApplicationStep;
use App\Modules\Setup\Steps\GeneralStep;
use App\Modules\Setup\Steps\MailStep;
use App\Modules\Setup\Steps\SetupStep;
use App\Modules\Setup\Steps\SignInStep;
use App\Modules\Setup\Steps\UpdatesStep;
use App\Modules\System\Audit\AuditLog;
use Closure;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The one list of steps, and which of them are done, skipped or open.
 */
final readonly class SetupProgress
{
    /** @var list<class-string<SetupStep>> */
    private const array STEPS = [
        AdministratorStep::class,
        GeneralStep::class,
        SignInStep::class,
        MailStep::class,
        UpdatesStep::class,
        ApplicationStep::class,
    ];

    public function __construct(private Container $container) {}

    /** @return array{steps: list<array{key: string, state: string, isRequired: bool}>, finishedAt: string|null} */
    public function report(): array
    {
        $state = SetupState::query()->sole();

        return [
            'steps' => array_map(fn (string $class): array => [
                'key' => $class::key(),
                'state' => $this->stateOf($class, $state),
                'isRequired' => $class::isRequired(),
            ], self::STEPS),
            'finishedAt' => Format::time($state->finished_at),
        ];
    }

    /**
     * Before the migrations of a new version ran, there is no setup to offer.
     */
    public function isOpen(): bool
    {
        try {
            return SetupState::query()->whereNull('finished_at')->exists();
        } catch (QueryException) {
            return false;
        }
    }

    public function step(string $key): ?SetupStep
    {
        $class = array_find(self::STEPS, fn (string $class): bool => $class::key() === $key);

        return $class === null ? null : $this->container->make($class);
    }

    public function skip(SetupStep $step): void
    {
        if ($step::isRequired()) {
            throw ValidationException::withMessages(['state' => __('This step cannot be skipped.')]);
        }

        $this->changeSkipped(fn (array $skipped): array => [...$skipped, $step::key()]);
    }

    public function open(SetupStep $step): void
    {
        $this->changeSkipped(fn (array $skipped): array => array_diff($skipped, [$step::key()]));
    }

    public function finish(): void
    {
        $isMissing = array_any(self::STEPS, fn (string $class): bool => $class::isRequired() && ! $this->container->make($class)->isDone());

        if ($isMissing) {
            throw ValidationException::withMessages(['setup' => __('Finish the first two steps before you end the setup.')]);
        }

        $isNew = SetupState::query()->whereNull('finished_at')->update(['finished_at' => now()]) > 0;

        if ($isNew) {
            AuditLog::record('setup.finished');
        }
    }

    /** @param  class-string<SetupStep>  $class */
    private function stateOf(string $class, SetupState $state): string
    {
        return match (true) {
            $this->container->make($class)->isDone() => 'done',
            in_array($class::key(), $state->skipped_steps, true) => 'skipped',
            default => 'open',
        };
    }

    /** @param  Closure(list<string>): array<array-key, string>  $change */
    private function changeSkipped(Closure $change): void
    {
        DB::transaction(function () use ($change): void {
            $state = SetupState::query()->lockForUpdate()->sole();
            $state->update(['skipped_steps' => array_values(array_unique($change($state->skipped_steps)))]);
        });
    }
}
