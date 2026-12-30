<?php

declare(strict_types=1);

namespace App\Console\Demo;

use App\Core\Enums\EventType;

/**
 * The code problems of the demo with traces in the shape the intake stores.
 */
final class DemoTraces
{
    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        return [
            'gateway' => self::exception(
                'App\Payments\GatewayTimeout',
                'The payment gateway did not answer within 10 seconds',
                [
                    self::own('app/Payments/CardGateway.php', 84, 'App\Payments\CardGateway->send(array)', [
                        81 => '        try {',
                        82 => '            $response = $this->client->timeout(10)->post($this->endpoint, $payload);',
                        83 => '        } catch (ConnectionException $exception) {',
                        84 => '            throw GatewayTimeout::after(10, $exception);',
                        85 => '        }',
                        86 => '',
                        87 => '        return PaymentResult::from($response);',
                    ]),
                    self::own('app/Checkout/PlaceOrder.php', 47, 'App\Payments\CardGateway->charge(object)', [
                        44 => '        $order = $this->orders->reserve($cart);',
                        45 => '',
                        46 => '        // the reservation ends after fifteen minutes',
                        47 => '        $payment = $this->gateway->charge($order);',
                        48 => '',
                        49 => '        return $order->confirm($payment);',
                    ]),
                    self::own('app/Http/Controllers/CheckoutController.php', 31, 'App\Checkout\PlaceOrder->handle(object)', [
                        29 => '    public function store(CheckoutRequest $request, PlaceOrder $placeOrder): RedirectResponse',
                        30 => '    {',
                        31 => '        $order = $placeOrder->handle($request->cart());',
                        32 => '',
                        33 => "        return redirect()->route('orders.show', \$order);",
                    ]),
                    self::library('vendor/laravel/framework/src/Illuminate/Routing/ControllerDispatcher.php', 46, 'App\Http\Controllers\CheckoutController->store()'),
                    self::library('vendor/laravel/framework/src/Illuminate/Routing/Route.php', 265, 'Illuminate\Routing\ControllerDispatcher->dispatch()'),
                    self::library('vendor/laravel/framework/src/Illuminate/Routing/Router.php', 822, 'Illuminate\Routing\Route->run()'),
                ],
                'request',
                'POST /checkout',
            ),
            'cart' => self::exception(
                'TypeError',
                'App\Cart\Cart::add(): Argument #1 ($product) must be of type App\Models\Product, null given',
                [
                    self::own('app/Cart/Cart.php', 22, '', [
                        20 => '    public function __construct(private Session $session) {}',
                        21 => '',
                        22 => '    public function add(Product $product, int $quantity = 1): void',
                        23 => '    {',
                        24 => '        $this->lines[$product->id] = new CartLine($product, $quantity);',
                        25 => '    }',
                    ]),
                    self::own('app/Http/Controllers/CartController.php', 38, 'App\Cart\Cart->add(null, 1)', [
                        36 => "        \$product = Product::query()->published()->find(\$request->integer('product'));",
                        37 => '',
                        38 => "        \$this->cart->add(\$product, \$request->integer('quantity', 1));",
                        39 => '',
                        40 => '        return new CartResource($this->cart);',
                    ]),
                    self::library('vendor/laravel/framework/src/Illuminate/Routing/ControllerDispatcher.php', 46, 'App\Http\Controllers\CartController->store()'),
                ],
                'request',
                'POST /cart/items',
            ),
            'stock' => self::exception(
                'App\Stock\SupplierRefused',
                'The supplier answered with status 429',
                [
                    self::own('app/Stock/SupplierClient.php', 59, 'App\Stock\SupplierClient->page(int)', [
                        56 => '        $response = $this->http->get("/stock?page={$page}");',
                        57 => '',
                        58 => '        if ($response->failed()) {',
                        59 => '            throw new SupplierRefused($response->status());',
                        60 => '        }',
                    ]),
                    self::own('app/Jobs/SyncStockLevels.php', 34, 'App\Stock\SupplierClient->all()', [
                        32 => '    public function handle(SupplierClient $supplier, StockLevels $levels): void',
                        33 => '    {',
                        34 => '        foreach ($supplier->all() as $page) {',
                        35 => '            $levels->update($page);',
                        36 => '        }',
                    ]),
                    self::library('vendor/laravel/framework/src/Illuminate/Queue/CallQueuedHandler.php', 129, 'App\Jobs\SyncStockLevels->handle()'),
                ],
                'job',
                'App\Jobs\SyncStockLevels',
                EventType::JobAttempt,
            ),
            'label' => self::exception(
                'ErrorException',
                'Undefined array key "packstation"',
                [
                    self::own('app/Shipping/LabelBuilder.php', 112, '', [
                        110 => '        $address = $order->shipping;',
                        111 => '',
                        112 => "        return \$address['packstation'] ?? \$address['street'].' '.\$address['number'];",
                        113 => '    }',
                    ]),
                    self::own('app/Shipping/LabelBuilder.php', 71, 'App\Shipping\LabelBuilder->addressLine(object)', null),
                    self::library('vendor/laravel/framework/src/Illuminate/Foundation/Console/Kernel.php', 201, 'Illuminate\Console\Application->run()'),
                ],
                'request',
                'GET /orders/{order}/label',
            ),
            'picking' => self::exception(
                'Illuminate\Database\QueryException',
                'SQLSTATE[08006] connection to server at "db" failed: FATAL: sorry, too many clients already',
                [
                    self::library('vendor/laravel/framework/src/Illuminate/Database/Connection.php', 838, 'Illuminate\Database\Connection->runQueryCallback()'),
                    self::own('app/Picking/RoutePlanner.php', 41, 'Illuminate\Database\Eloquent\Builder->get()', [
                        39 => '        $open = PickingOrder::query()',
                        40 => "            ->where('zone', \$zone)",
                        41 => '            ->whereNull(\'picked_at\')->get();',
                        42 => '',
                        43 => '        return $this->shortestPath($open);',
                    ]),
                    self::own('app/Jobs/PlanPickingRoute.php', 28, 'App\Picking\RoutePlanner->plan(string)', null),
                ],
                'job',
                'App\Jobs\PlanPickingRoute',
                EventType::JobAttempt,
            ),
            'calendar' => self::exception(
                'CalendarConflictError',
                'Room 214 is already taken between 14:00 and 15:00',
                [
                    self::own('src/calendar/reserve.ts', 63, 'CalendarService.reserve', [
                        60 => '    const conflict = await this.store.findOverlap(room, from, to);',
                        61 => '',
                        62 => '    if (conflict !== null) {',
                        63 => '      throw new CalendarConflictError(room, from, to);',
                        64 => '    }',
                    ]),
                    self::own('src/routes/reservations.ts', 27, 'createReservation', [
                        25 => "app.post('/reservations', async (request, reply) => {",
                        26 => '  const body = reservationSchema.parse(request.body);',
                        27 => '  const reservation = await calendar.reserve(body.room, body.from, body.to);',
                        28 => '  return reply.code(201).send(reservation);',
                    ]),
                    self::library('node_modules/fastify/lib/handleRequest.js', 137, 'preHandlerCallback'),
                ],
                'request',
                'POST /reservations',
            ),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $trace
     * @return array<string, mixed>
     */
    private static function exception(
        string $class,
        string $message,
        array $trace,
        string $origin,
        string $originName,
        EventType $source = EventType::Request,
    ): array {
        $place = collect($trace)->firstWhere('isApplication', true)['file'];
        [$file, $line] = explode(':', $place);

        return [
            'key' => "exception|{$class}|{$file}",
            'title' => "{$class}: {$message}",
            'source' => $source,
            'originName' => $originName,
            'payload' => [
                'exceptionClass' => $class,
                'message' => $message,
                'file' => $file,
                'line' => (int) $line,
                'trace' => $trace,
                'origin' => $origin,
                'originName' => $originName,
            ],
        ];
    }

    /**
     * @param  array<int, string>|null  $code
     * @return array<string, mixed>
     */
    private static function own(string $file, int $line, string $source, ?array $code): array
    {
        return ['file' => "{$file}:{$line}", 'source' => $source, 'code' => $code, 'isApplication' => true];
    }

    /** @return array<string, mixed> */
    private static function library(string $file, int $line, string $source): array
    {
        return ['file' => "{$file}:{$line}", 'source' => $source, 'code' => null, 'isApplication' => false];
    }
}
