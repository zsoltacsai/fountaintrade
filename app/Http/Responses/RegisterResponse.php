<?php

declare(strict_types=1);

namespace App\Http\Responses;

use App\Models\User;
use FountainTrade\Core\Contracts\Tenancy\TenantRegistration;
use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\RegisterResponse as RegisterResponseContract;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

final readonly class RegisterResponse implements RegisterResponseContract
{
    public function __construct(private TenantRegistration $registration) {}

    public function toResponse($request): Response
    {
        $user = $request->user();

        if ($user instanceof User) {
            $this->registration->activateSession($request, $user);
        }

        return $request->wantsJson()
            ? new JsonResponse('', Response::HTTP_CREATED)
            : redirect()->intended(Fortify::redirects('register'));
    }
}
