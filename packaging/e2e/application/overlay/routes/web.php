<?php

declare(strict_types=1);

use App\Jobs\ImportOrder;
use Illuminate\Support\Facades\Route;
use Monitor\Laravel\Facades\Monitor;

Route::get('/orders/{order}', function (string $order): never {
    throw new DomainException("The order {$order} has no customer");
});

Route::get('/imports/{count}', function (int $count): array {
    for ($number = 1; $number <= $count; $number++) {
        ImportOrder::dispatch($number);
    }

    return ['queued' => $count];
});

Route::get('/ticks/{number}', function (int $number): array {
    Monitor::event('outage.tick', ['number' => $number]);

    return ['tick' => $number];
});
