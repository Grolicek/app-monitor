<?php

declare(strict_types=1);

namespace App\Modules\System\Http;

use App\Http\Api\Support\Answer;
use App\Modules\System\Settings\SectionResource;
use App\Modules\System\Settings\SettingsEditor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class SettingsController
{
    public function __construct(private SettingsEditor $editor, private SectionResource $resource) {}

    public function index(): JsonResponse
    {
        return Answer::list($this->resource->all());
    }

    public function show(string $section): JsonResponse
    {
        $this->ensureKnown($section);

        return Answer::record($this->resource->one($section));
    }

    public function update(Request $request, string $section): JsonResponse
    {
        $this->ensureKnown($section);
        $this->editor->save($section, $request->json()->all(), $request->user());

        return Answer::record($this->resource->one($section));
    }

    public function destroy(string $section): JsonResponse
    {
        $this->ensureKnown($section);
        $this->editor->reset($section);

        return Answer::record($this->resource->one($section));
    }

    public function test(Request $request, string $section): JsonResponse
    {
        $this->ensureKnown($section);
        abort_unless($this->editor->canTest($section), 404);

        return Answer::record($this->editor->test($section, $request->array('values'), $request->array('input'))->toArray());
    }

    private function ensureKnown(string $section): void
    {
        abort_unless(in_array($section, $this->editor->sections(), true), 404);
    }
}
