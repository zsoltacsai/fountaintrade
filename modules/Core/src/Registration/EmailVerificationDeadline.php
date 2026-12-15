<?php

declare(strict_types=1);

namespace FountainTrade\Core\Registration;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Notifications\Messages\MailMessage;

final readonly class EmailVerificationDeadline
{
    public function __construct(
        private UnverifiedRegistrationPolicy $policy,
        private ConfigRepository $config,
    ) {}

    public function register(): void
    {
        if ($this->policy->enabled()) {
            $this->config->set('auth.verification.expire', $this->policy->ttlHours() * 60);
        }

        $policy = $this->policy;

        VerifyEmail::toMailUsing(static function (mixed $notifiable, string $url) use ($policy): MailMessage {
            $message = (new MailMessage)
                ->subject(__('Verify your email address'))
                ->line(__('Please click the button below to verify your email address.'));

            if ($notifiable instanceof User && $notifiable->registration_expires_at !== null) {
                $message->line(__('core::registration.verification.deadline', ['hours' => $policy->ttlHours()]));
            }

            return $message
                ->action(__('Verify Email Address'), $url)
                ->line(__('If you did not create an account, no further action is required.'));
        });
    }
}
