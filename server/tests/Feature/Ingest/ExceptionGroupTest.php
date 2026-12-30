<?php

declare(strict_types=1);

use App\Modules\Ingest\Reading\ExceptionReader;
use App\Modules\Ingest\Reading\Fields;

function exceptionGroup(array $exception): string
{
    return app(ExceptionReader::class)->read(new Fields(['class' => 'DomainException', 'message' => 'Failed', ...$exception]))['groupKey'];
}

function phpTrace(string $file, string $function): array
{
    return [
        ['file' => 'vendor/acme/client/src/Http.php:99', 'source' => ''],
        ['file' => $file, 'source' => 'Acme\\Http->send()'],
        ['file' => 'vendor/laravel/framework/src/Pipeline.php:5', 'source' => $function],
    ];
}

it('survives a moved line, another message and another vendor version', function (): void {
    $before = exceptionGroup(['message' => 'Order ACME is late', 'trace' => phpTrace('app/Orders.php:10', 'App\\Orders->ship()')]);
    $after = exceptionGroup(['message' => 'Order Jan is late', 'trace' => phpTrace('app\\Orders.php:42', 'App\\Orders->ship(string)')]);

    expect($after)->toBe($before);
});

it('tells functions, files and classes apart', function (): void {
    $groups = [
        exceptionGroup(['trace' => phpTrace('app/Orders.php:10', 'App\\Orders->ship()')]),
        exceptionGroup(['trace' => phpTrace('app/Orders.php:10', 'App\\Orders->pack()')]),
        exceptionGroup(['trace' => phpTrace('app/Stock.php:10', 'App\\Orders->ship()')]),
        exceptionGroup(['class' => 'LogicException', 'trace' => phpTrace('app/Orders.php:10', 'App\\Orders->ship()')]),
    ];

    expect(array_unique($groups))->toHaveCount(4);
});

it('uses the message for engine errors, closures and traces without application code', function (array $exception): void {
    $first = exceptionGroup([...$exception, 'message' => 'Undefined array key "a" in row 5']);
    $same = exceptionGroup([...$exception, 'message' => 'Undefined array key "b" in row 81']);
    $other = exceptionGroup([...$exception, 'message' => 'Undefined variable $x']);

    expect($same)->toBe($first)->and($other)->not->toBe($first);
})->with([
    'engine' => [['class' => 'ErrorException', 'trace' => phpTrace('app/Orders.php:10', 'App\\Orders->ship()')]],
    'closure' => [['trace' => phpTrace('routes/web.php:10', 'Illuminate\\Routing\\RouteFileRegistrar->{closure:/app/routes/web.php:8}()')]],
    'library only' => [['trace' => [['file' => 'vendor/a/b.php:1', 'source' => '']]]],
    'no trace' => [[]],
]);

it('reads the stack text of a Node error', function (): void {
    $stack = "TypeError: x is not a function\n    at charge (/srv/app/releases/12/src/pay.js:%d:7)\n    at node:internal/process:1:2\n    at Layer.handle (/srv/app/node_modules/express/layer.js:95:5)";
    $read = fn (int $line): array => app(ExceptionReader::class)->read(new Fields(['class' => 'PaymentError', 'message' => 'm', 'trace' => sprintf($stack, $line)]));

    expect($read(5)['payload']['trace'])->toHaveCount(3)
        ->and($read(5)['payload']['trace'][0])->toMatchArray(['file' => '/srv/app/releases/12/src/pay.js:5', 'source' => 'charge', 'isApplication' => true])
        ->and($read(5)['payload']['trace'][2]['isApplication'])->toBeFalse()
        ->and($read(5)['groupKey'])->toBe('exception|PaymentError|src/pay.js|charge')->toBe($read(9)['groupKey']);
});

it('handles hostile traces', function (mixed $trace): void {
    expect(app(ExceptionReader::class)->read(new Fields(['class' => 'A', 'message' => 'm', 'trace' => $trace]))['groupKey'])->toBeString();
})->with([
    'numbers' => [[1, 2, null]],
    'nested' => [[['file' => ['x'], 'code' => 'y']]],
    'cut JSON' => ['[{"file":"a'],
    'long text' => [str_repeat('at (', 100_000)],
    'many frames' => [array_fill(0, 10_000, ['file' => 'app/a.php', 'line' => 1, 'code' => array_fill(0, 100, 'x')])],
]);
