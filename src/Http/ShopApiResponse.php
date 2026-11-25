<?php

declare(strict_types=1);

namespace Capell\ShopApi\Http;

use Illuminate\Http\JsonResponse;

final class ShopApiResponse
{
    /** @param array<string, mixed> $body */
    public static function json(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    public static function error(string $code, int $status): JsonResponse
    {
        return self::json(['error' => $code], $status);
    }
}
