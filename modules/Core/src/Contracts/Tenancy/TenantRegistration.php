<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Tenancy;

use App\Models\User;
use Illuminate\Http\Request;

interface TenantRegistration
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function register(array $input): User;

    public function activateSession(Request $request, User $user): void;

    /**
     * @return array<string, mixed>
     */
    public function viewData(?string $referralCode = null): array;
}
