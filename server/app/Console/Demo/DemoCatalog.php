<?php

declare(strict_types=1);

namespace App\Console\Demo;

use App\Core\Enums\ServiceStatus;

/**
 * What the demo workspace monitors. Times are minutes before the moment of the run.
 */
final class DemoCatalog
{
    private const int DAY = 1440;

    /** @return list<array<string, mixed>> */
    public static function projects(): array
    {
        return [self::shop(), self::warehouse(), self::booking(), self::notifications()];
    }

    /** @return array<string, mixed> */
    private static function shop(): array
    {
        $routes = fn (float $scale): array => [
            DemoGroup::route('GET', '/', 9 * $scale, 85),
            DemoGroup::route('GET', '/products/{product}', 14 * $scale, 120),
            DemoGroup::route('GET', '/categories/{category}', 8 * $scale, 160),
            DemoGroup::route('GET', '/search', 5 * $scale, 240, 0.1),
            DemoGroup::route('POST', '/cart/items', 3 * $scale, 95, 0.2),
            DemoGroup::route('GET', '/checkout', 1.6 * $scale, 180),
            DemoGroup::job('App\Jobs\SendOrderConfirmation', 'mail', 1.1 * $scale, 640, 0.1),
            DemoGroup::job('App\Jobs\UpdateSearchIndex', 'default', 2.4 * $scale, 210, 0.05),
            DemoGroup::task('php artisan carts:prune', '0 * * * *', 60, 2_300),
            DemoGroup::task('php artisan sitemap:generate', '0 3 * * *', self::DAY, 48_000),
        ];

        return [
            'name' => 'Shop', 'slug' => 'shop', 'platform' => 'laravel',
            'environments' => [
                [
                    'name' => 'Production', 'isProduction' => true, 'releases' => ['4.18.2', '4.18.1', '4.18.0', '4.17.3', '4.17.2', '4.17.0'], 'releasedMinutesAgo' => 150,
                    'hosts' => ['shop-web-1', 'shop-web-2'],
                    'services' => [
                        self::service('Web', 'web', ServiceStatus::Ok, dependsOn: ['Database', 'Cache']),
                        self::service('Worker', 'worker', ServiceStatus::Ok, dependsOn: ['Database', 'Cache']),
                        self::service('Scheduler', 'scheduler', ServiceStatus::Ok, dependsOn: ['Database']),
                        self::service('Database', 'database', ServiceStatus::Ok, [self::health('connections', 'ok', '42 connections'), self::health('replication', 'ok', '0.4 s')]),
                        self::service('Cache', 'cache', ServiceStatus::Ok, [self::health('memory', 'ok', '61 %')]),
                    ],
                    'groups' => [
                        ...$routes(1),
                        DemoGroup::route('POST', '/checkout', 2.4, 420, 0.3, ['failurePercent' => 34, 'fromMinutes' => 140, 'toMinutes' => 0, 'slowdown' => 3.2]),
                        DemoGroup::route('GET', '/products/{product}/recommendations', 4, 700, 0.1, ['failurePercent' => 0.2, 'fromMinutes' => 380, 'toMinutes' => 0, 'slowdown' => 2.6]),
                        DemoGroup::job('App\Jobs\SyncStockLevels', 'imports', 0.3, 5_200, 1, ['failurePercent' => 22, 'fromMinutes' => 700, 'toMinutes' => 15]),
                        self::exceptionGroup('gateway', 0.7, 140, 0),
                        self::exceptionGroup('cart', 0.012, 9 * self::DAY, 40),
                        self::exceptionGroup('stock', 0.05, 700, 15),
                    ],
                    'queues' => [['redis', 'default', 4, 12], ['redis', 'mail', 1, 3], ['redis', 'imports', 37, 95]],
                ],
                [
                    'name' => 'Staging', 'isProduction' => false, 'releases' => ['4.19.0-rc.1', '4.18.2', '4.18.1'], 'releasedMinutesAgo' => 420,
                    'hosts' => ['staging-1'],
                    'services' => [
                        self::service('Web', 'web', ServiceStatus::Ok, dependsOn: ['Database']),
                        self::service('Worker', 'worker', ServiceStatus::Ok, dependsOn: ['Database']),
                        self::service('Database', 'database', ServiceStatus::Ok),
                    ],
                    'groups' => [
                        ...$routes(0.02),
                        DemoGroup::route('GET', '/orders/{order}/label', 0.03, 330, 12),
                        self::exceptionGroup('label', 0.01, 3 * self::DAY, 65),
                    ],
                    'queues' => [['redis', 'default', 0, 0], ['redis', 'mail', 0, 0]],
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function warehouse(): array
    {
        $outage = ['failurePercent' => 38, 'fromMinutes' => 26, 'toMinutes' => 0, 'slowdown' => 4.0];
        $routes = fn (float $scale, ?array $incident): array => [
            DemoGroup::route('POST', '/api/scans', 11 * $scale, 45, 0.02, $incident),
            DemoGroup::route('GET', '/api/orders/next', 6 * $scale, 130, 0.05, $incident),
            DemoGroup::route('PATCH', '/api/orders/{order}', 5 * $scale, 90, 0.05, $incident),
            DemoGroup::route('GET', '/stock/{location}', 3 * $scale, 210, 0.05, $incident),
            DemoGroup::job('App\Jobs\PlanPickingRoute', 'picking', 2.2 * $scale, 820, 0.1, $incident === null ? null : [...$incident, 'failurePercent' => 55]),
            DemoGroup::job('App\Jobs\PrintLabel', 'labels', 3.1 * $scale, 380, 0.1),
            DemoGroup::task('php artisan stock:recount', '30 2 * * *', self::DAY, 610_000),
            DemoGroup::task('php artisan carriers:refresh', '*/15 * * * *', 15, 3_400),
        ];

        return [
            'name' => 'Warehouse', 'slug' => 'warehouse', 'platform' => 'laravel',
            'environments' => [
                [
                    'name' => 'Production', 'isProduction' => true, 'releases' => ['2026.12.3', '2026.12.2', '2026.12.1', '2026.11.4'], 'releasedMinutesAgo' => 4 * self::DAY,
                    'hosts' => ['warehouse-1', 'warehouse-2'],
                    'services' => [
                        self::service('API', 'web', ServiceStatus::Critical, [
                            self::health('database:connected', 'critical', 'false', 'FATAL: sorry, too many clients already'),
                            self::health('cache:connected', 'ok', 'true'),
                        ], ['Database'], 24),
                        self::service('Worker', 'worker', ServiceStatus::Warning, [self::health('queue:oldest', 'warning', '1310 s')], ['Database'], 21),
                        self::service('Scanner gateway', 'service', ServiceStatus::Ok, [self::health('devices:online', 'ok', '46 devices')], ['API']),
                        self::service('Database', 'database', ServiceStatus::Critical, [
                            self::health('connections', 'critical', '100 of 100', 'No connection is free for new clients.'),
                            self::health('disk', 'ok', '58 %'),
                        ], sinceMinutes: 26),
                    ],
                    'groups' => [...$routes(1, $outage), self::exceptionGroup('picking', 0.9, 26, 0)],
                    'queues' => [['database', 'picking', 184, 1310], ['database', 'labels', 6, 14]],
                ],
                [
                    'name' => 'Staging', 'isProduction' => false, 'releases' => ['2027.1.0-beta', '2026.12.3'], 'releasedMinutesAgo' => 2 * self::DAY,
                    'hosts' => ['staging-1'],
                    'services' => [
                        self::service('API', 'web', ServiceStatus::Ok, dependsOn: ['Database']),
                        self::service('Worker', 'worker', ServiceStatus::Silent, dependsOn: ['Database'], sinceMinutes: 1900),
                        self::service('Database', 'database', ServiceStatus::Ok),
                    ],
                    'groups' => $routes(0.03, null),
                    'queues' => [['database', 'picking', 0, 0]],
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function booking(): array
    {
        $routes = fn (float $scale): array => [
            DemoGroup::route('GET', '/rooms', 6 * $scale, 60),
            DemoGroup::route('GET', '/rooms/:id/calendar', 8 * $scale, 140),
            DemoGroup::route('POST', '/reservations', 1.4 * $scale, 190, 0.6),
            DemoGroup::route('DELETE', '/reservations/:id', 0.3 * $scale, 110, 0.1),
            DemoGroup::job('sync-calendar', 'calendar', 1.8 * $scale, 1_250, 0.3),
            DemoGroup::job('send-reminder', 'mail', 0.7 * $scale, 480, 0.1),
            DemoGroup::task('release-unconfirmed-rooms', '*/5 * * * *', 5, 340),
        ];

        return [
            'name' => 'Booking', 'slug' => 'booking', 'platform' => 'node',
            'environments' => [
                [
                    'name' => 'Production', 'isProduction' => true, 'releases' => ['v9.2.0', 'v9.1.4', 'v9.1.3', 'v9.1.0'], 'releasedMinutesAgo' => 6 * self::DAY,
                    'hosts' => ['booking-a', 'booking-b'],
                    'services' => [
                        self::service('API', 'web', ServiceStatus::Ok, [self::health('eventloop:lag', 'ok', '3 ms')], ['Database']),
                        self::service('Calendar sync', 'worker', ServiceStatus::Ok, dependsOn: ['Database']),
                        self::service('Database', 'database', ServiceStatus::Ok),
                    ],
                    'groups' => [...$routes(1), self::exceptionGroup('calendar', 0.02, 12 * self::DAY, 25)],
                    'queues' => [['bullmq', 'calendar', 2, 5], ['bullmq', 'mail', 0, 0]],
                ],
                [
                    'name' => 'Staging', 'isProduction' => false, 'releases' => ['v9.3.0-next.2', 'v9.2.0'], 'releasedMinutesAgo' => 900,
                    'hosts' => ['staging-2'],
                    'services' => [
                        self::service('API', 'web', ServiceStatus::Ok, dependsOn: ['Database']),
                        self::service('Calendar sync', 'worker', ServiceStatus::Silent, dependsOn: ['Database'], sinceMinutes: 4),
                        self::service('Database', 'database', ServiceStatus::Ok),
                    ],
                    'groups' => $routes(0.02),
                    'queues' => [['bullmq', 'calendar', 0, 0]],
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function notifications(): array
    {
        $routes = fn (float $scale): array => [
            DemoGroup::route('POST', '/v1/messages', 17 * $scale, 18, 0.02),
            DemoGroup::route('GET', '/v1/messages/{id}', 4 * $scale, 9, 0.01),
            DemoGroup::route('POST', '/v1/webhooks/delivery', 12 * $scale, 12, 0.02),
            DemoGroup::job('deliver-push', 'push', 13 * $scale, 160, 0.2),
            DemoGroup::job('deliver-sms', 'sms', 2.5 * $scale, 540, 0.4),
        ];

        return [
            'name' => 'Notification hub', 'slug' => 'notification-hub', 'platform' => 'rust',
            'environments' => [
                [
                    'name' => 'Production', 'isProduction' => true, 'releases' => ['1.7.1', '1.7.0', '1.6.2'], 'releasedMinutesAgo' => 11 * self::DAY,
                    'hosts' => ['hub-1', 'hub-2', 'hub-3'],
                    'services' => [
                        self::service('Hub', 'service', ServiceStatus::Ok, [self::health('sockets:open', 'ok', '2318 connections')], ['Broker']),
                        self::service('SMS gateway', 'service', ServiceStatus::Ok, [self::health('modem:signal', 'ok', '-71 dBm')], ['Broker']),
                        self::service('Broker', 'broker', ServiceStatus::Ok),
                    ],
                    'groups' => $routes(1),
                    'queues' => [['amqp', 'push', 9, 1], ['amqp', 'sms', 2, 4]],
                ],
                [
                    'name' => 'Staging', 'isProduction' => false, 'releases' => ['1.8.0-dev', '1.7.1'], 'releasedMinutesAgo' => 1300,
                    'hosts' => ['staging-2'],
                    'services' => [
                        self::service('Hub', 'service', ServiceStatus::Ok, dependsOn: ['Broker']),
                        self::service('SMS gateway', 'service', ServiceStatus::Warning, [
                            self::health('modem:signal', 'warning', '-104 dBm', 'The signal is weak.'),
                        ], ['Broker'], 95),
                        self::service('Broker', 'broker', ServiceStatus::Ok),
                    ],
                    'groups' => $routes(0.02),
                    'queues' => [['amqp', 'push', 0, 0], ['amqp', 'sms', 23, 540]],
                ],
            ],
        ];
    }

    private static function exceptionGroup(string $trace, float $perMinute, int $fromMinutes, int $toMinutes): DemoGroup
    {
        $exception = DemoTraces::all()[$trace];

        return DemoGroup::exception($exception['key'], $exception['title'], $perMinute, $fromMinutes, $toMinutes);
    }

    /**
     * @param  list<array<string, string|null>>  $health
     * @param  list<string>  $dependsOn
     * @return array<string, mixed>
     */
    private static function service(
        string $name,
        string $kind,
        ServiceStatus $status,
        array $health = [],
        array $dependsOn = [],
        int $sinceMinutes = 8 * self::DAY,
    ): array {
        return compact('name', 'kind', 'status', 'health', 'dependsOn', 'sinceMinutes');
    }

    /** @return array<string, string|null> */
    private static function health(string $name, string $status, string $value, ?string $output = null): array
    {
        return compact('name', 'status', 'value', 'output');
    }
}
