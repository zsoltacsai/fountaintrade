<?php

declare(strict_types=1);

namespace App\Http\Controllers\TwoFactor;

use Illuminate\Http\Request;
use Laravel\Fortify\Http\Controllers\RecoveryCodeController;
use Symfony\Component\HttpFoundation\Response;

final class RecoveryCodesController extends RecoveryCodeController
{
    public function index(Request $request): never
    {
        abort(Response::HTTP_GONE);
    }
}
