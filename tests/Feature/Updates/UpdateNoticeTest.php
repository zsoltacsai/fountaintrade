<?php

declare(strict_types=1);

namespace Tests\Feature\Updates;

use App\Notifications\UpdateNotice;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\App;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class UpdateNoticeTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function locales(): array
    {
        return ['english' => ['en', 'Vendolum 2.1.0 is available'], 'hungarian' => ['hu', 'Elérhető a Vendolum 2.1.0']];
    }

    #[DataProvider('locales')]
    public function test_the_version_is_substituted_in_the_available_notice(string $locale, string $subject): void
    {
        App::setLocale($locale);

        $message = (new UpdateNotice('available', '2.1.0', 'detail'))->toMail(new AnonymousNotifiable);

        $this->assertSame($subject, $message->subject);
        $this->assertStringContainsString('2.1.0', $message->introLines[0]);
        $this->assertStringNotContainsString(':version', $message->introLines[0]);
    }

    #[DataProvider('locales')]
    public function test_the_version_is_substituted_in_the_failed_notice(string $locale, string $unused): void
    {
        App::setLocale($locale);

        $message = (new UpdateNotice('failed', '2.1.0', 'detail'))->toMail(new AnonymousNotifiable);

        $this->assertStringContainsString('2.1.0', $message->subject);
        $this->assertStringContainsString('2.1.0', $message->introLines[0]);
        $this->assertStringNotContainsString(':version', $message->subject.$message->introLines[0]);
        $this->assertStringNotContainsString('{version}', $message->subject.$message->introLines[0]);
    }
}
