<?php

declare(strict_types=1);

namespace Tests\Feature\Problems;

use App\Core\Contracts\Detector;
use App\Core\Enums\EventType;
use App\Core\Enums\ProblemKind;
use App\Core\ModuleRegistry;
use App\Models\Environment;
use App\Models\Problem;
use App\Models\Service;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Exceptions;
use RuntimeException;

require_once __DIR__.'/helpers.php';

final class BrokenDetector implements Detector
{
    public static ?int $environmentId = null;

    public static function key(): string
    {
        return 'broken';
    }

    public function detect(Environment $environment): iterable
    {
        if ($environment->id === self::$environmentId) {
            throw new RuntimeException('Broken detector');
        }

        return [];
    }
}

beforeEach(function (): void {
    startOn();
    $this->first = environment();
    $this->second = environment();

    foreach ([$this->first, $this->second] as $environment) {
        Service::factory()->for($environment)->create(['expected_every_seconds' => 60, 'last_seen_at' => now()->subHour()]);
    }
});

it('evaluates every environment and survives a broken detector', function (): void {
    Exceptions::fake();
    BrokenDetector::$environmentId = $this->first->id;
    app(ModuleRegistry::class)->register(Detector::class, BrokenDetector::class);

    $this->artisan('problems:evaluate')->assertSuccessful();

    expect(Problem::query()->where('kind', ProblemKind::Silence)->count())->toBe(2);
    Exceptions::assertReported(RuntimeException::class);
});

it('does nothing while another evaluation runs', function (): void {
    $lock = Cache::lock('problems:evaluate', 60);
    $lock->get();
    $this->artisan('problems:evaluate')->assertSuccessful();
    expect(Problem::query()->count())->toBe(0);

    $lock->release();
    $this->artisan('problems:evaluate')->assertSuccessful();
    expect(Problem::query()->count())->toBe(2);
});

it('runs every minute', function (): void {
    $event = collect(app(Schedule::class)->events())->sole(fn ($event) => str_contains((string) $event->command, 'problems:evaluate'));

    expect($event->expression)->toBe('* * * * *');
});

it('writes titles in the language of the workspace', function (): void {
    $environment = environment(workspace: ['locale' => 'sk']);
    events($environment, EventType::JobAttempt, 1, 'failed', 'Import');
    evaluate($environment);

    expect(Problem::query()->where('environment_id', $environment->id)->sole()->title)->toBe('Úloha Import zlyhala')
        ->and(app()->getLocale())->toBe('en');
});
