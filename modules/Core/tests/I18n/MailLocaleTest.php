<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\I18n;

use App\Models\User;
use FountainTrade\Core\Tests\I18n\Fixtures\QueuedVerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

final class MailLocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_exposes_supported_locale_preference_only(): void
    {
        $this->assertSame('hu', User::factory()->make(['locale' => 'hu'])->preferredLocale());
        $this->assertNull(User::factory()->make(['locale' => null])->preferredLocale());
        $this->assertNull(User::factory()->make(['locale' => 'fr'])->preferredLocale());
    }

    public function test_password_reset_mail_uses_recipient_locale_from_english_request(): void
    {
        $user = User::factory()->create(['locale' => 'hu']);

        $this->withSession(['locale' => 'en'])
            ->withHeaders(['Accept-Language' => 'en-US,en;q=0.9'])
            ->post(route('password.email'), ['email' => $user->email])
            ->assertSessionHasNoErrors();

        $this->assertSame('en', App::getLocale());

        $email = $this->lastSentEmail();
        $this->assertSame('Jelszó visszaállítása', $email->getSubject());
        $this->assertStringContainsString('jelszó-visszaállítási kérés érkezett a fiókjához', (string) $email->getHtmlBody());
        $this->assertStringContainsString('Minden jog fenntartva.', (string) $email->getHtmlBody());
    }

    public function test_verification_mail_follows_each_recipient_locale(): void
    {
        App::setLocale('en');

        User::factory()->unverified()->create(['locale' => 'hu'])->sendEmailVerificationNotification();
        $this->assertSame('Erősítse meg az e-mail-címét', $this->lastSentEmail()->getSubject());

        User::factory()->unverified()->create(['locale' => 'en'])->sendEmailVerificationNotification();
        $this->assertSame('Verify your email address', $this->lastSentEmail()->getSubject());

        $this->assertSame('en', App::getLocale());
    }

    public function test_queued_notification_is_rendered_in_recipient_locale(): void
    {
        App::setLocale('en');

        $user = User::factory()->unverified()->create(['locale' => 'hu']);
        $user->notify(new QueuedVerifyEmail);

        $email = $this->lastSentEmail();
        $this->assertSame('Erősítse meg az e-mail-címét', $email->getSubject());
        $this->assertStringContainsString('E-mail-cím megerősítése', (string) $email->getHtmlBody());
        $this->assertSame('en', App::getLocale());
    }

    private function lastSentEmail(): Email
    {
        $transport = Mail::mailer()->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);

        $sent = $transport->messages()->last();
        $this->assertInstanceOf(SentMessage::class, $sent);

        $email = $sent->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $email);

        return $email;
    }
}
