<?php

declare(strict_types=1);

namespace App\Modules\Setup\Http;

use App\Http\Api\Support\Answer;
use App\Modules\Setup\SetupProgress;
use App\Modules\Setup\Steps\SetupStep;
use App\Modules\Setup\Suggestions\Asker;
use App\Modules\Setup\Suggestions\SuggestionDesk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final readonly class SetupController
{
    public function __construct(private SetupProgress $progress) {}

    public function show(): JsonResponse
    {
        return Answer::record($this->progress->report());
    }

    public function update(Request $request, string $step): JsonResponse
    {
        $found = $this->find($step);
        $input = $request->validate(['state' => ['required', Rule::in(['skipped', 'open'])]]);

        if ($input['state'] === 'skipped') {
            $this->progress->skip($found);
        } else {
            $this->progress->open($found);
        }

        return $this->show();
    }

    public function check(string $step): JsonResponse
    {
        $check = $this->find($step)->check();

        return Answer::record(['key' => $step, 'status' => $check->status->value, 'message' => $check->message]);
    }

    public function suggestions(Request $request, SuggestionDesk $desk): JsonResponse
    {
        $step = $request->query('step');
        $values = $desk->for(Asker::of($request), is_string($step) ? $step : null);

        return Answer::record(array_map(fn (array $fields): object => (object) $fields, $values));
    }

    public function finish(): JsonResponse
    {
        $this->progress->finish();

        return $this->show();
    }

    private function find(string $key): SetupStep
    {
        return $this->progress->step($key) ?? abort(404);
    }
}
