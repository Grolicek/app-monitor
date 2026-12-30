<?php

declare(strict_types=1);

namespace Tests\Feature\Problems;

use App\Core\Enums\NotificationReason;
use App\Core\Enums\ProblemKind;
use App\Core\Enums\ProblemState;
use App\Core\Enums\Severity;
use App\Models\Problem;
use App\Models\Service;
use App\Modules\Problems\Channels\WebhookChannel;
use App\Modules\Problems\Notifications\MessageBuilder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/helpers.php';

it('sends the body the Laravel extension reads', function (): void {
    startOn();
    config(['app.url' => 'https://monitor.example.com']);
    Http::fake(['hooks.example.com/*' => Http::response('', 204)]);
    $environment = environment(['name' => 'Production', 'is_production' => true], ['name' => 'Shop'], ['slug' => 'acme']);
    $problem = Problem::factory()->for($environment)->create([
        'id' => 7,
        'service_id' => Service::factory()->for($environment)->create(['name' => 'Worker'])->id,
        'title' => 'The queue redis:default does not move',
        'kind' => ProblemKind::StuckQueue,
        'severity' => Severity::Critical,
        'state' => ProblemState::Acknowledged,
        'occurrences' => 3,
        'opened_at' => now(),
        'context' => ['facts' => [['label' => 'Waiting jobs', 'value' => '120']]],
    ]);

    app(WebhookChannel::class)->send(
        ['url' => 'https://hooks.example.com/in', 'secret' => str_repeat('s', 32)],
        app(MessageBuilder::class)->forProblem($problem->fresh(), NotificationReason::Worsened),
    );

    $expected = json_decode((string) file_get_contents(base_path('../extensions/laravel/tests/Fixtures/webhook.json')), true);
    Http::assertSent(function (Request $request) use ($expected): bool {
        expect($request->data())->toEqualCanonicalizing($expected)->and($request->data())->toBe($expected);

        return true;
    });
});
