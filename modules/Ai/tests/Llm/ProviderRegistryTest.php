<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tests\Llm;

use FountainTrade\Ai\Llm\FakeModelProvider;
use FountainTrade\Ai\Llm\ModelFailureKind;
use FountainTrade\Ai\Llm\ModelFinish;
use FountainTrade\Ai\Llm\ModelMessage;
use FountainTrade\Ai\Llm\ModelProviderFailed;
use FountainTrade\Ai\Llm\ModelProviderUnavailable;
use FountainTrade\Ai\Llm\ModelRequest;
use FountainTrade\Ai\Llm\ModelResponse;
use FountainTrade\Ai\Llm\ModelRole;
use FountainTrade\Ai\Llm\OpenAiCompatibleProvider;
use FountainTrade\Ai\Llm\ProviderProfile;
use FountainTrade\Ai\Llm\ProviderRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

final class ProviderRegistryTest extends TestCase
{
    use RefreshDatabase;

    private function registry(): ProviderRegistry
    {
        return $this->app->make(ProviderRegistry::class);
    }

    private function unavailable(callable $callback): string
    {
        try {
            $callback();
        } catch (ModelProviderUnavailable $exception) {
            return $exception->reason;
        }

        $this->fail('The provider was available.');
    }

    private function chatRequest(): ModelRequest
    {
        return new ModelRequest('s', [new ModelMessage(ModelRole::User, 'q')]);
    }

    public function test_the_shipped_default_is_the_fake_profile_and_both_live_profiles_are_listed(): void
    {
        $this->assertSame('fake', $this->registry()->defaultProfile());
        $this->assertSame(['fake', 'primary', 'local'], $this->registry()->profiles());
    }

    public function test_the_fake_provider_answers_outside_production_without_any_flag(): void
    {
        $provider = $this->registry()->resolve();

        $this->assertInstanceOf(FakeModelProvider::class, $provider);
        $this->assertSame('fake', $provider->profile());
        $this->assertSame('Fake model response.', $provider->complete($this->chatRequest())->text);
    }

    public function test_the_fake_provider_is_not_available_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->assertSame(ModelProviderUnavailable::FAKE_IN_PRODUCTION, $this->unavailable(fn () => $this->registry()->resolve('fake')));
    }

    public function test_a_live_profile_needs_the_platform_flag(): void
    {
        config()->set('ai.models.profiles.primary', ['driver' => 'openai_compatible', 'base_url' => 'https://models.example.test/v1', 'model' => 'm', 'api_key' => 'k']);

        $this->assertSame(ModelProviderUnavailable::LIVE_MODEL_DISABLED, $this->unavailable(fn () => $this->registry()->resolve('primary')));

        $this->enableFeature('ai.live-model');

        $this->assertInstanceOf(OpenAiCompatibleProvider::class, $this->registry()->resolve('primary'));
    }

    public function test_the_provider_and_the_model_come_from_the_configuration_and_can_be_switched(): void
    {
        $this->enableFeature('ai.live-model');
        config()->set('ai.models.profiles.local', ['driver' => 'openai_compatible', 'base_url' => 'http://10.0.0.5:8000/v1', 'model' => 'local-70b']);
        config()->set('ai.models.default', 'local');

        $provider = $this->registry()->resolve();

        $this->assertInstanceOf(OpenAiCompatibleProvider::class, $provider);
        $this->assertSame('local', $provider->profile());
    }

    public function test_an_unconfigured_live_profile_is_unavailable(): void
    {
        $this->enableFeature('ai.live-model');

        $this->assertSame(ModelProviderUnavailable::NOT_CONFIGURED, $this->unavailable(fn () => $this->registry()->resolve('primary')));
    }

    public function test_unknown_profiles_and_drivers_are_unavailable(): void
    {
        $this->enableFeature('ai.live-model');
        config()->set('ai.models.profiles.odd', ['driver' => 'carrier-pigeon']);
        config()->set('ai.models.profiles.broken', ['model' => 'x']);

        $this->assertSame(ModelProviderUnavailable::UNKNOWN_PROFILE, $this->unavailable(fn () => $this->registry()->resolve('nope')));
        $this->assertSame(ModelProviderUnavailable::UNKNOWN_PROFILE, $this->unavailable(fn () => $this->registry()->resolve('../../etc')));
        $this->assertSame(ModelProviderUnavailable::UNKNOWN_DRIVER, $this->unavailable(fn () => $this->registry()->resolve('odd')));
        $this->assertSame(ModelProviderUnavailable::UNKNOWN_DRIVER, $this->unavailable(fn () => $this->registry()->resolve('broken')));
    }

    public function test_a_new_adapter_can_be_added_without_touching_the_callers(): void
    {
        $this->enableFeature('ai.live-model');
        config()->set('ai.models.profiles.hosted', ['driver' => 'custom', 'model' => 'x']);
        $added = new FakeModelProvider('hosted', [new ModelResponse('from the custom adapter')]);
        $this->registry()->extend('custom', static fn (ProviderProfile $profile): FakeModelProvider => $added);

        $provider = $this->registry()->resolve('hosted');

        $this->assertSame('from the custom adapter', $provider->complete($this->chatRequest())->text);
    }

    public function test_a_custom_live_adapter_is_closed_by_the_flag_too(): void
    {
        config()->set('ai.models.profiles.hosted', ['driver' => 'custom']);
        $this->registry()->extend('custom', static fn (ProviderProfile $profile): FakeModelProvider => new FakeModelProvider('hosted'));

        $this->assertSame(ModelProviderUnavailable::LIVE_MODEL_DISABLED, $this->unavailable(fn () => $this->registry()->resolve('hosted')));
    }

    public function test_the_fake_provider_follows_a_script_and_records_the_requests(): void
    {
        $fake = new FakeModelProvider('fake', [new ModelResponse('one'), new ModelProviderFailed(ModelFailureKind::Timeout)]);

        $this->assertSame('one', $fake->complete($this->chatRequest())->text);

        try {
            $fake->complete($this->chatRequest());
            $this->fail('The scripted failure was not raised.');
        } catch (ModelProviderFailed $failure) {
            $this->assertSame(ModelFailureKind::Timeout, $failure->kind);
        }

        $this->assertSame(ModelFinish::Stop, $fake->complete($this->chatRequest())->finish);
        $this->assertCount(3, $fake->requests);
    }

    public function test_a_request_is_validated(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ModelRequest('s', []);
    }
}
