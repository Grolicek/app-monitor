<?php

declare(strict_types=1);

namespace App\Modules\Export\Http;

use App\Models\Environment;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

final class ReadSummaryController
{
    private const int SECONDS_UNTIL_FIRST_SUMMARY = 30;

    /** Returns only the stored JSON, so a request never searches events. */
    public function __invoke(Request $request): Response
    {
        $token = (string) $request->bearerToken();
        $export = $token === '' ? null : DB::table('exports')
            ->where('token_hash', Environment::hashToken($token))
            ->where('type', 'zabbix')
            ->where('is_enabled', true)
            ->first(['id', 'summary']);

        if ($export === null) {
            return $this->json('{"message":"Unauthenticated."}', 401)->header('WWW-Authenticate', 'Bearer');
        }

        $this->rememberReading((int) $export->id);

        if ($export->summary === null) {
            return $this->json('{"message":"The first summary is not ready yet."}', 503)
                ->header('Retry-After', (string) self::SECONDS_UNTIL_FIRST_SUMMARY);
        }

        $response = $this->json($export->summary, 200);
        $response->setEtag(hash('xxh128', $export->summary));
        $response->isNotModified($request);

        return $response;
    }

    private function json(string $body, int $status): Response
    {
        return new Response($body, $status, [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'private, no-cache',
        ]);
    }

    private function rememberReading(int $exportId): void
    {
        DB::table('exports')
            ->where('id', $exportId)
            ->whereRaw('(last_read_at is null or last_read_at <= ?)', [now()->subMinute()->toIso8601String()])
            ->update(['last_read_at' => now()]);
    }
}
