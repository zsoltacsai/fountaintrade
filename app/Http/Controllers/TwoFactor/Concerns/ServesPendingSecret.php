<?php

declare(strict_types=1);

namespace App\Http\Controllers\TwoFactor\Concerns;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

trait ServesPendingSecret
{
    private function pendingUser(Request $request): User
    {
        $user = $request->user();

        abort_unless(
            $user instanceof User && is_string($user->two_factor_secret) && $user->two_factor_confirmed_at === null,
            Response::HTTP_NOT_FOUND,
        );

        return $user;
    }

    /**
     * @param  array<string, string>  $payload
     */
    private function noStore(array $payload): JsonResponse
    {
        return response()->json($payload)->header('Cache-Control', 'no-store, private');
    }
}
