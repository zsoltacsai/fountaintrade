<?php

declare(strict_types=1);

use App\Http\Controllers\ResendWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('api/mail/v1/webhooks/resend', ResendWebhookController::class)
    ->middleware('throttle:resend-webhook')
    ->name('mail.webhooks.resend');
