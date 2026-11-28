<?php

declare(strict_types=1);

namespace Tests\Unit\Logging;

use App\Logging\SensitiveDataRedactor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class SensitiveDataRedactorTest extends TestCase
{
    private const string MASK = SensitiveDataRedactor::MASK;

    private function redactor(): SensitiveDataRedactor
    {
        return new SensitiveDataRedactor(
            ['password', 'secret', 'token', 'api_key', 'authorization', 'cookie', 'pin'],
            ['s3cr3t-env-value'],
        );
    }

    public function test_sensitive_keys_are_masked_at_any_depth(): void
    {
        $redacted = $this->redactor()->redactArray([
            'email' => 'owner@example.test',
            'password' => 'hunter2-hunter2',
            'Password_Confirmation' => 'hunter2-hunter2',
            'headers' => ['Authorization' => 'Bearer abc', 'X-XSRF-TOKEN' => 'xyz', 'Accept' => 'text/html'],
            'settings' => ['nav' => ['client_secret' => 'nav-secret', 'pos_pin' => '1234']],
            'shipping' => 'courier',
        ]);

        $this->assertSame('owner@example.test', $redacted['email']);
        $this->assertSame(self::MASK, $redacted['password']);
        $this->assertSame(self::MASK, $redacted['Password_Confirmation']);
        $this->assertSame(['Authorization' => self::MASK, 'X-XSRF-TOKEN' => self::MASK, 'Accept' => 'text/html'], $redacted['headers']);
        $this->assertSame(['nav' => ['client_secret' => self::MASK, 'pos_pin' => self::MASK]], $redacted['settings']);
        $this->assertSame('courier', $redacted['shipping']);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function messages(): iterable
    {
        yield 'bearer token' => ['Authorization: Bearer eyAbc.def-123', 'eyAbc.def-123', 'Bearer '.self::MASK];
        yield 'jwt' => ['seen eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxMjMifQ.c2lnbmF0dXJl here', 'eyJhbGciOiJIUzI1NiJ9', 'seen '.self::MASK.' here'];
        yield 'url credentials' => ['redis://default:p4ss-word@redis:6379', 'p4ss-word', 'redis://default:'.self::MASK.'@redis'];
        yield 'bcrypt hash in sql' => ['insert into users values (bob, $2y$04$abcdefghijklmnopqrstuuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0)', 'abcdefghijklmnop', 'bob, '.self::MASK.')'];
        yield 'query string' => ['GET /callback?api_key=live-123&page=2', 'live-123', 'api_key='.self::MASK.'&page=2'];
        yield 'json pair' => ['payload {"password":"hunter2-hunter2","name":"Bob"}', 'hunter2-hunter2', '"password":"'.self::MASK.'"'];
        yield 'sql comparison' => ['select * from devices where pin = 4321', '4321', 'pin = '.self::MASK];
        yield 'known environment value' => ['connecting with s3cr3t-env-value now', 's3cr3t-env-value', 'with '.self::MASK.' now'];
    }

    #[DataProvider('messages')]
    public function test_secrets_are_masked_in_free_text(string $message, string $secret, string $expected): void
    {
        $redacted = $this->redactor()->redactString($message);

        $this->assertStringNotContainsString($secret, $redacted);
        $this->assertStringContainsString($expected, $redacted);
    }

    public function test_ordinary_text_is_left_untouched(): void
    {
        $message = 'Order 1042 shipped to shipping=courier, total=1990 HUF';

        $this->assertSame($message, $this->redactor()->redactString($message));
    }

    public function test_exceptions_are_converted_with_masked_message_and_trace(): void
    {
        $exception = new RuntimeException('outer api_key=outer-key', 0, new RuntimeException('inner Bearer inner-token'));

        $redacted = $this->redactor()->redactArray(['exception' => $exception])['exception'];

        $this->assertIsArray($redacted);
        $this->assertSame(RuntimeException::class, $redacted['class']);
        $this->assertSame('outer api_key='.self::MASK, $redacted['message']);
        $this->assertSame('inner Bearer '.self::MASK, $redacted['previous']['message']);
        $this->assertStringNotContainsString('outer-key', (string) json_encode($redacted));
        $this->assertStringNotContainsString('inner-token', (string) json_encode($redacted));
    }
}
