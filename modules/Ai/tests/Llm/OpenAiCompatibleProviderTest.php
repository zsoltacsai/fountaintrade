<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tests\Llm;

use FountainTrade\Ai\Llm\ModelFailureKind;
use FountainTrade\Ai\Llm\ModelFinish;
use FountainTrade\Ai\Llm\ModelMessage;
use FountainTrade\Ai\Llm\ModelProviderFailed;
use FountainTrade\Ai\Llm\ModelProviderUnavailable;
use FountainTrade\Ai\Llm\ModelRequest;
use FountainTrade\Ai\Llm\ModelRole;
use FountainTrade\Ai\Llm\ModelTool;
use FountainTrade\Ai\Llm\OpenAiCompatibleProvider;
use FountainTrade\Ai\Llm\ProviderProfile;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class OpenAiCompatibleProviderTest extends TestCase
{
    private const string KEY = 'sk-test-canary-0123456789';

    /**
     * @param  array<string, mixed>  $options
     */
    private function provider(array $options = []): OpenAiCompatibleProvider
    {
        return new OpenAiCompatibleProvider($this->app->make(Factory::class), new ProviderProfile('primary', 'openai_compatible', [
            'base_url' => 'https://models.example.test/v1/',
            'model' => 'frontier-1',
            'api_key' => self::KEY,
            'retries' => 1,
            'retry_delay_ms' => 0,
            ...$options,
        ]));
    }

    private function chatRequest(bool $json = false): ModelRequest
    {
        return new ModelRequest('You explain stock findings.', [new ModelMessage(ModelRole::User, 'Why is SKU-1 low?')], expectJson: $json);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function completion(array $overrides = []): array
    {
        return [
            'model' => 'frontier-1-2026',
            'choices' => [['message' => ['role' => 'assistant', 'content' => 'It sold fast.'], 'finish_reason' => 'stop']],
            'usage' => ['prompt_tokens' => 21, 'completion_tokens' => 5],
            ...$overrides,
        ];
    }

    public function test_it_posts_the_request_to_the_configured_endpoint_with_the_key_and_reads_the_answer(): void
    {
        $this->app->make(Factory::class)->fake(['models.example.test/*' => Factory::response($this->completion())]);

        $response = $this->provider()->complete($this->chatRequest());

        $this->assertSame('It sold fast.', $response->text);
        $this->assertSame(ModelFinish::Stop, $response->finish);
        $this->assertSame(21, $response->usage->inputTokens);
        $this->assertSame(5, $response->usage->outputTokens);
        $this->assertSame('frontier-1-2026', $response->model);
        $this->app->make(Factory::class)->assertSent(function (Request $request): bool {
            $body = $request->data();

            return $request->url() === 'https://models.example.test/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer '.self::KEY)
                && $body['model'] === 'frontier-1'
                && $body['messages'][0] === ['role' => 'system', 'content' => 'You explain stock findings.']
                && $body['messages'][1] === ['role' => 'user', 'content' => 'Why is SKU-1 low?']
                && ! isset($body['tools'])
                && ! isset($body['response_format']);
        });
    }

    public function test_a_local_endpoint_without_a_key_sends_no_authorization_header(): void
    {
        $this->app->make(Factory::class)->fake(['*' => Factory::response($this->completion())]);

        $this->provider(['base_url' => 'http://10.0.0.5:8000/v1', 'api_key' => null])->complete($this->chatRequest());

        $this->app->make(Factory::class)->assertSent(fn (Request $request): bool => $request->url() === 'http://10.0.0.5:8000/v1/chat/completions' && ! $request->hasHeader('Authorization'));
    }

    public function test_tools_and_the_json_mode_are_sent_only_when_asked_for(): void
    {
        $this->app->make(Factory::class)->fake(['*' => Factory::response($this->completion())]);
        $request = new ModelRequest('s', [new ModelMessage(ModelRole::User, 'q')], [new ModelTool('list_low_stock', 'Low stock', ['type' => 'object', 'properties' => []])], expectJson: true);

        $this->provider(['json_mode' => true])->complete($request);

        $this->app->make(Factory::class)->assertSent(fn (Request $sent): bool => $sent['tools'][0]['function']['name'] === 'list_low_stock' && $sent['response_format'] === ['type' => 'json_object']);
    }

    public function test_the_json_mode_is_off_unless_the_profile_enables_it(): void
    {
        $this->app->make(Factory::class)->fake(['*' => Factory::response($this->completion())]);

        $this->provider()->complete($this->chatRequest(true));

        $this->app->make(Factory::class)->assertSent(fn (Request $sent): bool => ! isset($sent['response_format']));
    }

    public function test_it_reads_tool_calls_and_sends_the_tool_results_back(): void
    {
        $http = $this->app->make(Factory::class);
        $http->fake(['*' => $http->sequence()
            ->push($this->completion(['choices' => [['message' => ['content' => null, 'tool_calls' => [['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'get_stock_levels', 'arguments' => '{"product_ids":[1]}']]]], 'finish_reason' => 'tool_calls']]]))
            ->push($this->completion())]);
        $provider = $this->provider();

        $first = $provider->complete($this->chatRequest());
        $call = $first->toolCalls[0];
        $provider->complete(new ModelRequest('s', [
            new ModelMessage(ModelRole::User, 'q'),
            new ModelMessage(ModelRole::Assistant, '', toolCalls: [$call]),
            new ModelMessage(ModelRole::Tool, '{"rows":[]}', toolCallId: $call->id),
        ]));

        $this->assertSame(ModelFinish::ToolCalls, $first->finish);
        $this->assertNull($first->text);
        $this->assertSame('get_stock_levels', $call->name);
        $this->assertSame(['product_ids' => [1]], $call->arguments);
        $this->app->make(Factory::class)->assertSent(fn (Request $sent): bool => isset($sent['messages'][2]['tool_calls'][0]) && $sent['messages'][2]['tool_calls'][0]['function']['arguments'] === '{"product_ids":[1]}' && $sent['messages'][3] === ['role' => 'tool', 'content' => '{"rows":[]}', 'tool_call_id' => 'call_1']);
    }

    /**
     * @return iterable<string, array{int, ModelFailureKind}>
     */
    public static function statuses(): iterable
    {
        yield '401' => [401, ModelFailureKind::Unauthorized];
        yield '403' => [403, ModelFailureKind::Unauthorized];
        yield '400' => [400, ModelFailureKind::BadRequest];
        yield '422' => [422, ModelFailureKind::BadRequest];
        yield '429' => [429, ModelFailureKind::RateLimited];
        yield '500' => [500, ModelFailureKind::Server];
        yield '503' => [503, ModelFailureKind::Server];
        yield '302' => [302, ModelFailureKind::InvalidResponse];
    }

    #[DataProvider('statuses')]
    public function test_a_failing_status_becomes_a_typed_failure_without_leaking_the_body_or_the_key(int $status, ModelFailureKind $kind): void
    {
        $this->app->make(Factory::class)->fake(['*' => Factory::response('upstream said '.self::KEY, $status)]);

        try {
            $this->provider()->complete($this->chatRequest());
            $this->fail('The failure was not raised.');
        } catch (ModelProviderFailed $failure) {
            $this->assertSame($kind, $failure->kind);
            $this->assertStringNotContainsString(self::KEY, $failure->getMessage());
            $this->assertStringNotContainsString('upstream', $failure->getMessage());
        }
    }

    public function test_a_rate_limit_carries_the_retry_after_seconds_and_is_not_retried(): void
    {
        $this->app->make(Factory::class)->fake(['*' => Factory::response('slow down', 429, ['Retry-After' => '17'])]);

        try {
            $this->provider()->complete($this->chatRequest());
            $this->fail('The failure was not raised.');
        } catch (ModelProviderFailed $failure) {
            $this->assertSame(17, $failure->retryAfterSeconds);
        }

        $this->app->make(Factory::class)->assertSentCount(1);
    }

    public function test_a_server_error_is_retried_once_and_can_recover(): void
    {
        $http = $this->app->make(Factory::class);
        $http->fake(['*' => $http->sequence()->push('boom', 502)->push($this->completion())]);

        $response = $this->provider()->complete($this->chatRequest());

        $this->assertSame('It sold fast.', $response->text);
        $this->app->make(Factory::class)->assertSentCount(2);
    }

    public function test_the_retry_budget_is_respected(): void
    {
        $this->app->make(Factory::class)->fake(['*' => Factory::response('boom', 500)]);

        try {
            $this->provider(['retries' => 2])->complete($this->chatRequest());
            $this->fail('The failure was not raised.');
        } catch (ModelProviderFailed) {
            $this->app->make(Factory::class)->assertSentCount(3);
        }
    }

    public function test_a_bad_request_is_never_retried(): void
    {
        $this->app->make(Factory::class)->fake(['*' => Factory::response('no', 400)]);

        try {
            $this->provider(['retries' => 2])->complete($this->chatRequest());
            $this->fail('The failure was not raised.');
        } catch (ModelProviderFailed) {
            $this->app->make(Factory::class)->assertSentCount(1);
        }
    }

    public function test_a_connection_failure_is_a_timeout_or_a_network_failure(): void
    {
        $this->app->make(Factory::class)->fake(['*' => static fn () => throw new ConnectionException('cURL error 28: Operation timed out after 30001 milliseconds with '.self::KEY)]);

        try {
            $this->provider(['retries' => 0])->complete($this->chatRequest());
            $this->fail('The failure was not raised.');
        } catch (ModelProviderFailed $failure) {
            $this->assertSame(ModelFailureKind::Timeout, $failure->kind);
            $this->assertStringNotContainsString(self::KEY, $failure->getMessage());
        }

        $this->app->make(Factory::class)->fake(['*' => static fn () => throw new ConnectionException('cURL error 7: Failed to connect')]);

        try {
            $this->provider(['retries' => 0])->complete($this->chatRequest());
            $this->fail('The failure was not raised.');
        } catch (ModelProviderFailed $failure) {
            $this->assertSame(ModelFailureKind::Network, $failure->kind);
        }
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function brokenBodies(): iterable
    {
        yield 'not json' => ['<html>'];
        yield 'no choices' => [['choices' => []]];
        yield 'content is not text' => [['choices' => [['message' => ['content' => ['x']]]]]];
        yield 'tool call without a name' => [['choices' => [['message' => ['content' => null, 'tool_calls' => [['id' => 'c1', 'function' => ['arguments' => '{}']]]]]]]];
        yield 'tool call with broken arguments' => [['choices' => [['message' => ['content' => null, 'tool_calls' => [['id' => 'c1', 'function' => ['name' => 'x', 'arguments' => '{nope']]]]]]]];
        yield 'too many tool calls' => [['choices' => [['message' => ['content' => null, 'tool_calls' => array_fill(0, 17, ['id' => 'c1', 'function' => ['name' => 'x', 'arguments' => '{}']])]]]]];
        yield 'oversized tool arguments' => [['choices' => [['message' => ['content' => null, 'tool_calls' => [['id' => 'c1', 'function' => ['name' => 'x', 'arguments' => '{"a":"'.str_repeat('a', 65_536).'"}']]]]]]]];
    }

    public function test_the_tool_call_limits_still_allow_the_maximum(): void
    {
        $this->app->make(Factory::class)->fake(['*' => Factory::response(['choices' => [['message' => ['content' => null, 'tool_calls' => array_fill(0, 16, ['id' => 'c1', 'function' => ['name' => 'x', 'arguments' => '{"a":"'.str_repeat('a', 65_000).'"}']])], 'finish_reason' => 'tool_calls']]], 200)]);

        $response = $this->provider(['retries' => 0])->complete($this->chatRequest());

        $this->assertCount(16, $response->toolCalls);
    }

    #[DataProvider('brokenBodies')]
    public function test_a_malformed_answer_is_an_invalid_response(mixed $body): void
    {
        $this->app->make(Factory::class)->fake(['*' => Factory::response($body, 200)]);

        try {
            $this->provider(['retries' => 0])->complete($this->chatRequest());
            $this->fail('The failure was not raised.');
        } catch (ModelProviderFailed $failure) {
            $this->assertSame(ModelFailureKind::InvalidResponse, $failure->kind);
        }
    }

    public function test_a_very_long_answer_is_cut_and_missing_usage_counts_as_zero(): void
    {
        $this->app->make(Factory::class)->fake(['*' => Factory::response(['choices' => [['message' => ['content' => str_repeat('á', 50_000)], 'finish_reason' => 'length']]])]);

        $response = $this->provider()->complete($this->chatRequest());

        $this->assertSame(32_000, mb_strlen((string) $response->text));
        $this->assertSame(ModelFinish::Length, $response->finish);
        $this->assertSame(0, $response->usage->inputTokens);
        $this->assertSame('frontier-1', $response->model);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function badConfigurations(): iterable
    {
        yield 'no url' => [['base_url' => null]];
        yield 'no model' => [['model' => null]];
        yield 'not a url' => [['base_url' => 'models.example.test']];
        yield 'file scheme' => [['base_url' => 'file:///etc/passwd']];
        yield 'credentials in the url' => [['base_url' => 'https://user:pass@models.example.test/v1']];
        yield 'query in the url' => [['base_url' => 'https://models.example.test/v1?key=x']];
    }

    /**
     * @param  array<string, mixed>  $options
     */
    #[DataProvider('badConfigurations')]
    public function test_an_incomplete_or_unsafe_configuration_is_unavailable(array $options): void
    {
        try {
            $this->provider($options);
            $this->fail('The configuration was accepted.');
        } catch (ModelProviderUnavailable $exception) {
            $this->assertSame(ModelProviderUnavailable::NOT_CONFIGURED, $exception->reason);
        }
    }

    public function test_the_profile_never_prints_its_options(): void
    {
        $profile = new ProviderProfile('primary', 'openai_compatible', ['api_key' => self::KEY]);

        $this->assertStringNotContainsString(self::KEY, print_r($profile, true));
        $this->assertStringNotContainsString(self::KEY, (string) json_encode($profile));
    }
}
