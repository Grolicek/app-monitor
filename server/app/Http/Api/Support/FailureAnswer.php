<?php

declare(strict_types=1);

namespace App\Http\Api\Support;

use App\Http\Middleware\UseRequestLocale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gives a failed request of the interface a sentence a person understands. Machines keep their own answers, and a
 * refused form already says what is wrong.
 */
final class FailureAnswer
{
    private const array MACHINE_PATHS = ['api/ingest/*', 'api/v1/ingest/*', 'api/deployments', 'api/agent-auth', 'export/*'];

    public static function translate(Response $response, Request $request): Response
    {
        $status = $response->getStatusCode();
        $locale = UseRequestLocale::of($request);
        $isOurs = $response instanceof JsonResponse && ! $request->is(...self::MACHINE_PATHS);

        if (! $isOurs || $status === Response::HTTP_UNPROCESSABLE_ENTITY || ! Lang::has("errors.{$status}", $locale)) {
            return $response;
        }

        $data = $response->getData(true);

        if (isset($data['code'])) {
            return $response;
        }

        return $response->setData([...$data, 'message' => __("errors.{$status}", [], $locale)]);
    }
}
