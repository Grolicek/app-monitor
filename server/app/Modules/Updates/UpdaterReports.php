<?php

declare(strict_types=1);

namespace App\Modules\Updates;

use App\Models\UpdateRun;
use App\Models\UpdateStatus;
use App\Modules\System\Audit\AuditLog;
use App\Modules\Updates\Enums\RunStatus;
use App\Modules\Updates\Enums\RunStep;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Takes what the updater found and did. Its input is as foreign as any other.
 */
final readonly class UpdaterReports
{
    public function __construct(private UpdateDesk $desk) {}

    /**
     * An answer that makes no sense still ends the check, so the interface does not wait for ever.
     *
     * @param  array<mixed>|null  $input
     *
     * @throws ValidationException
     */
    public function available(?array $input): void
    {
        try {
            $answer = Validator::make($input ?? [], [
                'error' => ['nullable', 'string'],
                'version' => ['required_without:error', 'string', $this->version()],
                'digest' => ['nullable', 'string', 'regex:/^sha256:[0-9a-f]{64}$/D'],
                'notes' => ['nullable', 'string'],
                'publishedAt' => ['nullable', 'string', 'max:40', 'date', 'after:1970-01-02', 'before:3000-01-01'],
            ])->validate();
        } catch (ValidationException $exception) {
            $this->checked(['check_error' => __('The updater sent an answer that the server does not understand.')]);

            throw $exception;
        }

        $this->checked(isset($answer['error']) ? [
            'check_error' => ForeignText::message($answer['error']) ?? __('The updater gave no reason.'),
        ] : [
            'available_version' => $answer['version'],
            'digest' => $answer['digest'] ?? null,
            'notes' => ForeignText::notes($answer['notes'] ?? null),
            'published_at' => isset($answer['publishedAt']) ? CarbonImmutable::parse($answer['publishedAt'])->utc() : null,
            'check_error' => null,
        ]);
    }

    /**
     * @param  array<mixed>|null  $input
     *
     * @throws ValidationException
     */
    public function progress(int $runId, ?array $input): bool
    {
        $report = Validator::make($input ?? [], [
            'status' => ['required', Rule::in(['running', 'succeeded', 'returned', 'failed'])],
            'step' => ['nullable', 'required_if:status,running', Rule::enum(RunStep::class)],
            'message' => ['nullable', 'string'],
            'backup' => ['nullable', 'array:name,bytes'],
            'backup.name' => ['required_with:backup', 'string', 'max:200', 'regex:/^[A-Za-z0-9][A-Za-z0-9._+-]*$/D'],
            'backup.bytes' => ['required_with:backup', 'integer:strict', 'min:0'],
        ])->validate();

        return $this->desk->change(function () use ($runId, $report): bool {
            $run = UpdateRun::query()->find($runId);

            if ($run === null) {
                return false;
            }

            $this->apply($run, $report);

            return true;
        });
    }

    /** @param  array<string, mixed>  $report */
    private function apply(UpdateRun $run, array $report): void
    {
        $status = RunStatus::from($report['status']);
        $isCorrection = $run->is_abandoned && ! $status->isOpen();

        if (! $run->status->isOpen() && ! $isCorrection) {
            return;
        }

        $now = CarbonImmutable::now();
        $step = RunStep::tryFrom($report['step'] ?? '');
        $isStepBack = $status->isOpen() && $step?->isBefore($run->step) === true;

        $run->fill([
            'status' => $status,
            'step' => $isStepBack || $step === null ? $run->step : $step,
            'message' => ForeignText::message($report['message'] ?? null) ?? ($status->isOpen() ? $run->message : null),
            'is_abandoned' => false,
            'reported_at' => $now,
            'started_at' => $run->started_at ?? $now,
            'finished_at' => $status->isOpen() ? null : $now,
        ]);

        if (filled($report['backup'] ?? null)) {
            $run->fill(['backup_name' => $report['backup']['name'], 'backup_bytes' => $report['backup']['bytes']]);
        }

        $run->save();

        if (! $status->isOpen()) {
            AuditLog::record($status->auditAction(), $run, [
                'version' => [$run->from_version, $run->to_version],
                ...($run->message === null ? [] : ['message' => [null, $run->message]]),
            ], isByServer: true);
        }
    }

    /** @param  array<string, mixed>  $values */
    private function checked(array $values): void
    {
        $this->desk->change(function (UpdateStatus $status) use ($values): void {
            $status->update([...$values, 'checked_at' => CarbonImmutable::now(), 'asked_check_at' => null]);
        });
    }

    private function version(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && Version::parse($value) === null) {
                $fail('The version does not follow semantic versioning.');
            }
        };
    }
}
