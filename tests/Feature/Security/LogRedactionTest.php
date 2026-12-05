<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Logging\RedactSensitiveData;
use App\Logging\SensitiveDataRedactor;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class LogRedactionTest extends TestCase
{
    private const string ENV_SECRET = 'env-secret-value-7f3c9a';

    private string $logFile;

    protected function setUp(): void
    {
        parent::setUp();

        putenv('FT_TEST_SERVICE_TOKEN='.self::ENV_SECRET);
        $_ENV['FT_TEST_SERVICE_TOKEN'] = self::ENV_SECRET;

        $this->logFile = storage_path('logs/redaction-test-'.uniqid().'.log');

        config([
            'logging.channels.single.path' => $this->logFile,
            'logging.channels.stack.channels' => ['single'],
        ]);
    }

    protected function tearDown(): void
    {
        putenv('FT_TEST_SERVICE_TOKEN');
        unset($_ENV['FT_TEST_SERVICE_TOKEN']);
        File::delete($this->logFile);

        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function channels(): iterable
    {
        yield 'single' => ['single'];
        yield 'stack' => ['stack'];
    }

    #[DataProvider('channels')]
    public function test_secrets_do_not_reach_the_log_file(string $channel): void
    {
        $appKey = (string) config('app.key');
        $this->assertNotSame('', $appKey);

        Log::channel($channel)->warning('Login for {email} failed with password=hunter2-hunter2 and Bearer abc.def.ghi', [
            'email' => 'owner@example.test',
            'password' => 'hunter2-hunter2',
            'headers' => ['authorization' => 'Bearer abc.def.ghi', 'cookie' => 'fountaintrade-session=cookie-value'],
            'api_key' => 'live-api-key-123',
            'note' => 'uses '.self::ENV_SECRET.' and '.$appKey,
        ]);

        $log = File::get($this->logFile);

        $this->assertStringContainsString('Login for owner@example.test failed', $log);
        $this->assertStringContainsString(SensitiveDataRedactor::MASK, $log);

        foreach (['hunter2-hunter2', 'abc.def.ghi', 'cookie-value', 'live-api-key-123', self::ENV_SECRET, $appKey] as $secret) {
            $this->assertStringNotContainsString($secret, $log);
        }
    }

    public function test_every_configured_channel_uses_the_redaction_tap(): void
    {
        /** @var array<string, array<string, mixed>> $channels */
        $channels = config('logging.channels');

        foreach ($channels as $name => $channel) {
            if ($name === 'emergency') {
                continue;
            }

            $this->assertContains(RedactSensitiveData::class, $channel['tap'] ?? [], "Log channel [{$name}] has no redaction tap.");
        }
    }

    public function test_nav_technical_user_keys_are_masked_in_context_and_free_text(): void
    {
        /** @var list<string> $keys */
        $keys = config('logging.redaction.keys');
        $redactor = new SensitiveDataRedactor($keys, []);

        $redacted = $redactor->redactArray([
            'signing_key' => 'nav-signing-key-value',
            'nav' => ['nav_payload' => ['exchange_key' => '1234567890123456', 'login' => 'tech-user', 'tax_number' => '12345678']],
            'request' => ['Exchange-Key' => '6543210987654321', 'Signing_Key' => 'other-signing-key'],
        ]);

        $this->assertSame(SensitiveDataRedactor::MASK, $redacted['signing_key']);
        $this->assertSame(SensitiveDataRedactor::MASK, $redacted['nav']['nav_payload']['exchange_key']);
        $this->assertSame('tech-user', $redacted['nav']['nav_payload']['login']);
        $this->assertSame(SensitiveDataRedactor::MASK, $redacted['nav']['nav_payload']['tax_number']);
        $this->assertSame(SensitiveDataRedactor::MASK, $redacted['request']['Exchange-Key']);
        $this->assertSame(SensitiveDataRedactor::MASK, $redacted['request']['Signing_Key']);

        $message = $redactor->redactString('payload {"signing_key":"nav-signing-key-value","exchange_key":"1234567890123456"}');

        $this->assertStringNotContainsString('nav-signing-key-value', $message);
        $this->assertStringNotContainsString('1234567890123456', $message);
    }
}
