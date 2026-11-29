<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Models\User;
use FountainTrade\Core\Contracts\Tenancy\TenantRegistration;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    public function __construct(private readonly TenantRegistration $registration) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function create(array $input): User
    {
        return $this->registration->register($input);
    }
}
