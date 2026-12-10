<?php

declare(strict_types=1);

namespace App\Http\Controllers\TwoFactor;

use App\Http\Controllers\TwoFactor\Concerns\ServesPendingSecret;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Controllers\TwoFactorSecretKeyController;

final class PendingSecretKeyController extends TwoFactorSecretKeyController
{
    use ServesPendingSecret;

    public function show(Request $request): JsonResponse
    {
        $user = $this->pendingUser($request);

        return $this->noStore([
            'secretKey' => Fortify::currentEncrypter()->decrypt($user->two_factor_secret),
        ]);
    }
}
