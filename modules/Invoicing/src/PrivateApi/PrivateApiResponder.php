<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\PrivateApi;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PrivateApiResponder
{
    public const string REQUEST_ID = 'private_api.request_id';

    public const string ERROR_CODE = 'private_api.error_code';

    public const string INVOICE_ID = 'private_api.invoice_id';

    public const string REPLAYED = 'private_api.replayed';

    public const string PRINCIPAL = 'private_api.principal';

    public static function respond(Request $request, ApiOutcome $outcome): JsonResponse
    {
        $body = $outcome->body;

        if (isset($body['error']) && is_array($body['error'])) {
            $body['error']['request_id'] = self::requestId($request);
        }

        $request->attributes->set(self::ERROR_CODE, $outcome->errorCode);
        $request->attributes->set(self::INVOICE_ID, $outcome->invoiceId);
        $request->attributes->set(self::REPLAYED, $outcome->replayed);

        $headers = $outcome->headers;

        if ($outcome->replayed) {
            $headers['Idempotent-Replayed'] = 'true';
        }

        return new JsonResponse($body, $outcome->status, $headers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param  array<string, mixed>  $details
     * @param  array<string, string>  $headers
     */
    public static function error(Request $request, int $status, string $code, string $message, array $details = [], array $headers = []): JsonResponse
    {
        return self::respond($request, ApiOutcome::error($status, $code, $message, $details, $headers));
    }

    public static function requestId(Request $request): string
    {
        $id = $request->attributes->get(self::REQUEST_ID);

        return is_string($id) ? $id : '';
    }
}
