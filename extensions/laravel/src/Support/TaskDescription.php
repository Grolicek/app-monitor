<?php

declare(strict_types=1);

namespace Monitor\Laravel\Support;

use Closure;
use DateTimeZone;
use Illuminate\Console\Application;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use ReflectionFunction;
use ReflectionProperty;

/**
 * Names a scheduled task the same way in the list of tasks and in the record of a run.
 */
final readonly class TaskDescription
{
    private const array NAMELESS = ['Closure', 'Callback'];

    private function __construct(
        public string $name,
        public string $cron,
        public string $timezone,
        public int $repeatSeconds,
    ) {}

    public static function of(Event $event, string $basePath): self
    {
        $timezone = $event->timezone instanceof DateTimeZone ? $event->timezone->getName() : (string) $event->timezone;

        return new self(
            name: $event instanceof CallbackEvent ? self::callbackName($event, $basePath) : self::commandName($event),
            cron: $event->expression,
            timezone: $timezone === '' ? 'UTC' : $timezone,
            repeatSeconds: (int) $event->repeatSeconds,
        );
    }

    public function group(): string
    {
        $group = "{$this->name},{$this->cron},{$this->timezone}";

        return $this->repeatSeconds > 0 ? "{$group},{$this->repeatSeconds}" : $group;
    }

    /**
     * @return array{name: string, cron: string, timezone: string, repeatSeconds: int}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'cron' => $this->cron,
            'timezone' => $this->timezone,
            'repeatSeconds' => $this->repeatSeconds,
        ];
    }

    private static function commandName(Event $event): string
    {
        $artisan = Application::artisanBinary();

        return str_replace(
            [Application::phpBinary(), $artisan],
            ['php', trim($artisan, '\'"')],
            (string) $event->command,
        );
    }

    private static function callbackName(CallbackEvent $event, string $basePath): string
    {
        $name = $event->getSummaryForDisplay();

        if (! in_array($name, self::NAMELESS, true)) {
            return $name;
        }

        $callback = (new ReflectionProperty(CallbackEvent::class, 'callback'))->getValue($event);

        if ($callback instanceof Closure) {
            $function = new ReflectionFunction($callback);
            $file = str_replace($basePath.DIRECTORY_SEPARATOR, '', (string) $function->getFileName());

            return "Closure at: {$file}:{$function->getStartLine()}";
        }

        if (is_array($callback)) {
            return is_string($callback[0]) ? $callback[0] : $callback[0]::class;
        }

        return is_object($callback) ? $callback::class : (string) $callback;
    }
}
