<?php

declare(strict_types=1);

namespace App\Http\Controllers\TwoFactor;

use App\Http\Controllers\TwoFactor\Concerns\ServesPendingSecret;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Http\Controllers\TwoFactorQrCodeController;

final class PendingQrCodeController extends TwoFactorQrCodeController
{
    use ServesPendingSecret;

    public function show(Request $request): JsonResponse
    {
        $user = $this->pendingUser($request);

        return $this->noStore([
            'svg' => $user->twoFactorQrCodeSvg(),
            'url' => $user->twoFactorQrCodeUrl(),
        ]);
    }
}
