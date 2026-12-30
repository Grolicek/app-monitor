<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Http\Middleware;

use App\Modules\Ingest\Http\IntakeRefused;
use App\Modules\Ingest\Reading\BodyDecoder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class DecodeBody
{
    private const string ATTRIBUTE = 'machine.body';

    public function __construct(private BodyDecoder $decoder) {}

    /**
     * @return array<string, mixed>
     */
    public static function body(Request $request): array
    {
        $body = $request->attributes->get(self::ATTRIBUTE);

        return is_array($body) ? $body : [];
    }

    public function handle(Request $request, Closure $next): Response
    {
        $maximumBytes = (int) config('monitor.ingest.maximum_bytes');

        if ((int) $request->headers->get('Content-Length', '0') > $maximumBytes) {
            throw IntakeRefused::tooLarge();
        }

        $encoding = strtolower(trim((string) $request->headers->get('Content-Encoding')));
        $body = $this->decoder->decode((string) $request->getContent(), $encoding, $maximumBytes);
        $request->attributes->set(self::ATTRIBUTE, $body);

        return $next($request);
    }
}
