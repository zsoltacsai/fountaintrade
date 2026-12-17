<?php

declare(strict_types=1);

namespace App\Providers;

use App\Mail\Resend\ResendClient;
use App\Mail\Resend\ResendTransport;
use App\Mail\Resend\ResendWebhookVerifier;
use App\Mail\TrackedMailer;
use FountainTrade\Core\Contracts\Mail\TrackedMailSender;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;

final class ResendMailServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ResendClient::class, fn (Application $app): ResendClient => new ResendClient(
            $app->make(HttpFactory::class),
            config('services.resend.key') === null ? null : (string) config('services.resend.key'),
            (string) config('services.resend.base_url'),
            (int) config('services.resend.timeout'),
            (int) config('services.resend.connect_timeout'),
        ));

        $this->app->bind(ResendWebhookVerifier::class, fn (): ResendWebhookVerifier => new ResendWebhookVerifier(
            config('services.resend.webhook_secret') === null ? null : (string) config('services.resend.webhook_secret'),
            (int) config('services.resend.webhook_tolerance'),
        ));

        $this->app->singleton(TrackedMailSender::class, TrackedMailer::class);
    }

    public function boot(): void
    {
        Mail::extend('resend', fn (): ResendTransport => new ResendTransport(
            $this->app->make(ResendClient::class),
            $this->app->make(Dispatcher::class),
            $this->app->make(LoggerInterface::class),
        ));
    }
}
