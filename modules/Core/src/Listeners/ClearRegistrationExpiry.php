<?php

declare(strict_types=1);

namespace FountainTrade\Core\Listeners;

use App\Models\User;
use Illuminate\Auth\Events\Verified;

final class ClearRegistrationExpiry
{
    public function handle(Verified $event): void
    {
        $user = $event->user;

        if ($user instanceof User && $user->registration_expires_at !== null) {
            $user->forceFill(['registration_expires_at' => null])->saveQuietly();
        }
    }
}
