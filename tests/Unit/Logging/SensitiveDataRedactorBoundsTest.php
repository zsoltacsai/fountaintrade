<?php

declare(strict_types=1);

namespace Tests\Unit\Logging;

use App\Logging\SensitiveDataRedactor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SensitiveDataRedactorBoundsTest extends TestCase
{
    private const string MASK = SensitiveDataRedactor::MASK;

    private const string ENV_SECRET = 's3cr3t-env-value';

    private function redactor(): SensitiveDataRedactor
    {
        return new SensitiveDataRedactor(
            ['password', 'secret', 'token', 'api_key', 'authorization', 'cookie', 'pin'],
            [self::ENV_SECRET],
        );
    }

    public function test_a_very_large_message_is_truncated_without_exhausting_memory(): void
    {
        $text = 'The stream or file could not be opened: '.str_repeat('log line with api_key=live-123 '."\n", 1_000_000);
        $this->assertGreaterThan(30_000_000, strlen($text));

        $before = memory_get_usage();
        memory_reset_peak_usage();

        $redacted = $this->redactor()->redactString($text);

        $this->assertLessThan(16 * 1024 * 1024, memory_get_peak_usage() - $before);
        $this->assertLessThanOrEqual(4 * SensitiveDataRedactor::MAX_STRING_BYTES, strlen($redacted));
        $this->assertStringContainsString('[TRUNCATED', $redacted);
        $this->assertStringStartsWith('The stream or file could not be opened: ', $redacted);
        $this->assertStringContainsString('api_key='.self::MASK, $redacted);
        $this->assertStringNotContainsString('live-123', $redacted);
    }

    public function test_redaction_inside_the_kept_part_stays_correct(): void
    {
        $text = 'head Authorization: Bearer abc.def-123 and '.self::ENV_SECRET.' '.str_repeat('x', 200_000);

        $redacted = $this->redactor()->redactString($text);

        $this->assertStringContainsString('Bearer '.self::MASK, $redacted);
        $this->assertStringNotContainsString('abc.def-123', $redacted);
        $this->assertStringNotContainsString(self::ENV_SECRET, $redacted);
        $this->assertStringContainsString('[TRUNCATED', $redacted);
    }

    public function test_a_known_secret_straddling_the_cut_is_not_left_as_a_prefix(): void
    {
        $text = str_repeat('a', SensitiveDataRedactor::MAX_STRING_BYTES - 3).self::ENV_SECRET.str_repeat('b', 1000);

        $redacted = $this->redactor()->redactString($text);

        $this->assertStringNotContainsString('s3c', $redacted);
        $this->assertStringContainsString('[TRUNCATED', $redacted);
    }

    public function test_a_text_within_the_limit_is_not_marked_as_truncated(): void
    {
        $text = str_repeat('a', SensitiveDataRedactor::MAX_STRING_BYTES - 100).' pin = 4321';

        $redacted = $this->redactor()->redactString($text);

        $this->assertStringNotContainsString('TRUNCATED', $redacted);
        $this->assertStringEndsWith('pin = '.self::MASK, $redacted);
    }

    public function test_the_cut_never_splits_a_multibyte_character(): void
    {
        $text = str_repeat('é', SensitiveDataRedactor::MAX_STRING_BYTES);

        $redacted = $this->redactor()->redactString($text);

        $this->assertTrue(mb_check_encoding($redacted, 'UTF-8'));
        $this->assertStringContainsString('[TRUNCATED', $redacted);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function hostileInputs(): iterable
    {
        yield 'alternating identifier run' => [str_repeat('a1', 32_000)];
        yield 'long identifier run' => [str_repeat('abcdefghij', 6_000)];
        yield 'bearer with endless spaces' => ['Bearer'.str_repeat(' ', 60_000)];
        yield 'token without end' => ['Token '.str_repeat('x', 60_000)];
        yield 'jwt prefix without dots' => ['eyJ'.str_repeat('a', 60_000)];
        yield 'jwt with one dot' => ['eyJ'.str_repeat('a', 30_000).'.'.str_repeat('b', 30_000)];
        yield 'url scheme repeats' => [str_repeat('a://b:', 10_000)];
        yield 'bcrypt marker repeats' => [str_repeat('$2y$', 15_000)];
        yield 'key without value' => [str_repeat('password = ', 5_000)];
    }

    #[DataProvider('hostileInputs')]
    public function test_hostile_inputs_are_processed_in_bounded_time(string $input): void
    {
        $started = microtime(true);

        $redacted = $this->redactor()->redactString($input);

        $this->assertLessThan(3.0, microtime(true) - $started);
        $this->assertLessThanOrEqual(4 * SensitiveDataRedactor::MAX_STRING_BYTES, strlen($redacted));
    }

    public function test_a_failing_regular_expression_returns_a_placeholder_instead_of_the_raw_text(): void
    {
        $previousLimit = ini_get('pcre.backtrack_limit');
        $previousJit = ini_get('pcre.jit');
        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '1');

        try {
            $secret = str_repeat('x', 300);
            $redacted = $this->redactor()->redactString('Token '.$secret.' api_key=live-123');
        } finally {
            ini_set('pcre.backtrack_limit', (string) $previousLimit);
            ini_set('pcre.jit', (string) $previousJit);
        }

        $this->assertStringNotContainsString($secret, $redacted);
        $this->assertStringNotContainsString('live-123', $redacted);
    }

    public function test_very_deep_context_is_cut_instead_of_recursing_without_bound(): void
    {
        $context = ['password' => 'hunter2-hunter2'];

        for ($i = 0; $i < 200; $i++) {
            $context = ['level' => $context];
        }

        $redacted = $this->redactor()->redactArray($context);

        $this->assertStringNotContainsString('hunter2', (string) json_encode($redacted));
        $this->assertStringContainsString('_truncated', (string) json_encode($redacted));
    }

    public function test_a_very_long_key_is_still_recognised_by_its_ending(): void
    {
        $redacted = $this->redactor()->redactArray([str_repeat('x', 100_000).'_password' => 'hunter2-hunter2']);

        $this->assertSame([str_repeat('x', 100_000).'_password' => self::MASK], $redacted);
    }
}
