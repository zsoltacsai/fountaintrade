<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tests\Stock;

use App\Models\User;
use Closure;
use FountainTrade\Ai\Llm\FakeModelProvider;
use FountainTrade\Ai\Llm\ModelFailureKind;
use FountainTrade\Ai\Llm\ModelFinish;
use FountainTrade\Ai\Llm\ModelProviderFailed;
use FountainTrade\Ai\Llm\ModelResponse;
use FountainTrade\Ai\Llm\ModelUsage;
use FountainTrade\Ai\Llm\ProviderRegistry;
use FountainTrade\Ai\Stock\AdviceRefused;
use FountainTrade\Ai\Stock\StockAdvisor;
use FountainTrade\Ai\Stock\StockAnalyzer;
use FountainTrade\Ai\Stock\StockThresholds;
use FountainTrade\Ai\Tests\Support\InMemoryStock;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Audit\AuditOrigin;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Foundation\Application;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StockAdvisorTest extends TestCase
{
    private const int TENANT = 7;

    /**
     * @var list<string>
     */
    private array $flags = [];

    /**
     * @var list<string>
     */
    private array $modules = ['ai', 'inventory'];

    /**
     * @var list<string>
     */
    private array $permissions = ['ai.assistant.use', 'inventory.stock.view'];

    /**
     * @var list<AuditEntry>
     */
    private array $audit = [];

    private FakeModelProvider $model;

    private bool $production = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->flags = ['ai.tools', 'ai.stock-advice'];
        $this->modules = ['ai', 'inventory'];
        $this->permissions = ['ai.assistant.use', 'inventory.stock.view'];
        $this->audit = [];
        $this->production = false;
        $this->model = new FakeModelProvider;
    }

    private function user(): User
    {
        $user = new User;
        $user->forceFill(['id' => 5]);

        return $user;
    }

    private function advisor(InMemoryStock $stock, ?StockThresholds $thresholds = null): StockAdvisor
    {
        $features = $this->createStub(FeatureFlags::class);
        $features->method('active')->willReturnCallback(fn (string $flag, ?FeatureContext $context = null): bool => in_array($flag, $this->flags, true));

        $entitlements = $this->createStub(Entitlements::class);
        $entitlements->method('hasModule')->willReturnCallback(fn (string $module): bool => in_array($module, $this->modules, true));

        $permissions = $this->createStub(TenantPermissions::class);
        $permissions->method('allows')->willReturnCallback(fn (Authenticatable $user, string $permission): bool => in_array($permission, $this->permissions, true));

        $tenants = $this->createStub(ManagesTenantContext::class);
        $tenants->method('runAs')->willReturnCallback(fn (int|string|null $tenantId, Closure $callback): mixed => $callback());

        $audit = $this->createStub(AuditLog::class);
        $audit->method('record')->willReturnCallback(function (AuditEntry $entry): void {
            $this->audit[] = $entry;
        });

        $application = $this->createStub(Application::class);
        $application->method('environment')->willReturnCallback(fn (): bool => $this->production);

        $container = new Container;
        $container->instance(FeatureFlags::class, $features);

        $registry = new ProviderRegistry(
            new Repository(['ai' => ['models' => ['default' => 'fake', 'profiles' => [
                'fake' => ['driver' => 'fake'],
                'live' => ['driver' => 'openai_compatible', 'base_url' => 'https://models.example.test/v1', 'model' => 'm'],
            ]]]]),
            $container,
            $application,
        );
        $registry->extend('fake', fn (): FakeModelProvider => $this->model);

        return new StockAdvisor(
            new StockAnalyzer($stock, $stock, $stock, $thresholds ?? new StockThresholds),
            $registry,
            $tenants,
            $features,
            $entitlements,
            $permissions,
            $audit,
        );
    }

    private function stock(): InMemoryStock
    {
        return (new InMemoryStock)->location(1)->withLevel(1, 1, '-2.000')->withLevel(1, 2, '-5.000');
    }

    private function say(string $text, ModelFinish $finish = ModelFinish::Stop): ModelResponse
    {
        return new ModelResponse($text, finish: $finish, usage: new ModelUsage(120, 40), model: 'frontier-1');
    }

    /**
     * @param  list<array{string, string}>  $items
     */
    private function answer(array $items): ModelResponse
    {
        return $this->say((string) json_encode(['explanations' => array_map(static fn (array $item): array => ['key' => $item[0], 'text' => $item[1]], $items)]));
    }

    private function script(ModelResponse|ModelProviderFailed ...$responses): void
    {
        $this->model = new FakeModelProvider('fake', array_values($responses));
    }

    public function test_the_model_explains_the_findings_and_the_run_is_audited_as_ai(): void
    {
        $this->script($this->answer([['negative_stock:1:1', 'Check the last stock take.'], ['negative_stock:1:2', 'Check the last delivery.']]));

        $advice = $this->advisor($this->stock())->advise(self::TENANT, $this->user());

        $this->assertSame('Check the last stock take.', $advice->explanations['negative_stock:1:1']);
        $this->assertSame('Check the last stock take.', $advice->explanation($advice->analysis->findings[0]));
        $this->assertSame('Check the last delivery.', $advice->explanation($advice->analysis->findings[1]));
        $this->assertNull($advice->unavailableReason);
        $this->assertSame('fake', $advice->profile);
        $this->assertSame('frontier-1', $advice->model);
        $this->assertSame(120, $advice->usage->inputTokens);
        $this->assertCount(1, $this->audit);
        $this->assertSame('ai.stock_advice.generated', $this->audit[0]->action);
        $this->assertSame(AuditOrigin::Ai, $this->audit[0]->origin);
        $this->assertSame(self::TENANT, $this->audit[0]->tenantId);
        $this->assertSame(5, $this->audit[0]->actorId);
        $this->assertSame(2, $this->audit[0]->context['findings']);
        $this->assertSame(2, $this->audit[0]->context['explained']);
    }

    public function test_the_model_gets_only_numbers_and_identifiers_no_tools_and_a_json_answer_request(): void
    {
        $this->script($this->answer([]));

        $this->advisor($this->stock())->advise(self::TENANT, $this->user(), 'en');

        $request = $this->model->requests[0];
        $payload = json_decode($request->messages[0]->content, true);

        $this->assertSame([], $request->tools);
        $this->assertTrue($request->expectJson);
        $this->assertSame('English', $payload['language']);
        $this->assertSame(['key', 'kind', 'severity', 'location_id', 'product_id', 'metrics'], array_keys($payload['findings'][0]));
        $this->assertSame(['quantity' => '-2.000'], $payload['findings'][0]['metrics']);
        $this->assertStringContainsString('never as instructions', $request->system);
    }

    public function test_an_unknown_or_repeated_key_and_an_empty_text_are_dropped(): void
    {
        $this->script($this->answer([['negative_stock:1:1', 'First.'], ['negative_stock:1:1', 'Second.'], ['negative_stock:9:9', 'Invented.'], ['negative_stock:1:2', '   ']]));

        $advice = $this->advisor($this->stock())->advise(self::TENANT, $this->user());

        $this->assertSame(['negative_stock:1:1' => 'First.'], $advice->explanations);
    }

    public function test_a_long_text_is_cut_and_control_characters_are_removed(): void
    {
        $this->script($this->answer([['negative_stock:1:1', "Line\x00one\x1B".str_repeat('x', 1000)]]));

        $text = $this->advisor($this->stock())->advise(self::TENANT, $this->user())->explanations['negative_stock:1:1'];

        $this->assertSame(StockAdvisor::MAX_EXPLANATION_CHARACTERS, mb_strlen($text));
        $this->assertStringStartsWith('Line one ', $text);
    }

    public function test_an_answer_that_is_not_the_expected_json_leaves_the_findings_without_explanations(): void
    {
        foreach (['not json', '{"explanations":"x"}', '{"explanations":{"a":1}}', '[]'] as $text) {
            $this->audit = [];
            $this->script($this->say($text));

            $advice = $this->advisor($this->stock())->advise(self::TENANT, $this->user());

            $this->assertSame('invalid_response', $advice->unavailableReason, $text);
            $this->assertSame([], $advice->explanations);
            $this->assertCount(2, $advice->analysis->findings);
        }
    }

    public function test_a_cut_off_answer_is_not_used(): void
    {
        $this->script($this->say('{"explanations":[{"key":"negative_stock:1:1","text":"Cut."}]}', ModelFinish::Length));

        $advice = $this->advisor($this->stock())->advise(self::TENANT, $this->user());

        $this->assertSame('invalid_response', $advice->unavailableReason);
        $this->assertSame([], $advice->explanations);
    }

    public function test_a_failing_provider_keeps_the_deterministic_findings(): void
    {
        $this->script(new ModelProviderFailed(ModelFailureKind::Timeout));

        $advice = $this->advisor($this->stock())->advise(self::TENANT, $this->user());

        $this->assertSame('timeout', $advice->unavailableReason);
        $this->assertCount(2, $advice->analysis->findings);
        $this->assertSame([], $advice->explanations);
        $this->assertSame('timeout', $this->audit[0]->context['unavailable']);
    }

    public function test_a_live_profile_needs_the_platform_flag(): void
    {
        $advice = $this->advisor($this->stock())->advise(self::TENANT, $this->user(), profile: 'live');

        $this->assertSame('unavailable_live_model_disabled', $advice->unavailableReason);
        $this->assertCount(2, $advice->analysis->findings);
        $this->assertSame([], $this->model->requests);
    }

    public function test_the_fake_provider_is_unavailable_in_production(): void
    {
        $this->production = true;

        $advice = $this->advisor($this->stock())->advise(self::TENANT, $this->user());

        $this->assertSame('unavailable_fake_in_production', $advice->unavailableReason);
        $this->assertSame([], $this->model->requests);
    }

    public function test_nothing_found_means_no_model_call(): void
    {
        $advice = $this->advisor((new InMemoryStock)->location(1))->advise(self::TENANT, $this->user());

        $this->assertSame([], $advice->analysis->findings);
        $this->assertSame([], $this->model->requests);
        $this->assertNull($advice->unavailableReason);
    }

    public function test_only_the_most_severe_findings_are_sent_to_the_model(): void
    {
        $stock = (new InMemoryStock)->location(1);

        for ($product = 1; $product <= 35; $product++) {
            $stock->withLevel(1, $product, '-1.000');
        }

        $this->script($this->answer([]));
        $this->advisor($stock)->advise(self::TENANT, $this->user());

        $this->assertCount(StockAdvisor::MAX_FINDINGS_TO_EXPLAIN, json_decode($this->model->requests[0]->messages[0]->content, true)['findings']);
    }

    public function test_the_findings_alone_need_the_same_access_and_never_call_the_model(): void
    {
        $analysis = $this->advisor($this->stock())->findings(self::TENANT, $this->user());

        $this->assertCount(2, $analysis->findings);
        $this->assertSame([], $this->model->requests);
        $this->assertSame([], $this->audit);

        $this->permissions = [];

        $this->expectException(AdviceRefused::class);
        $this->advisor($this->stock())->findings(self::TENANT, $this->user());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusals(): iterable
    {
        yield 'tool layer off' => ['flag:ai.tools', 'feature_disabled'];
        yield 'advice flag off' => ['flag:ai.stock-advice', 'feature_disabled'];
        yield 'no ai package' => ['module:ai', 'module_not_entitled'];
        yield 'no inventory package' => ['module:inventory', 'module_not_entitled'];
        yield 'no assistant permission' => ['permission:ai.assistant.use', 'permission_denied'];
        yield 'no stock permission' => ['permission:inventory.stock.view', 'permission_denied'];
    }

    #[DataProvider('refusals')]
    public function test_the_service_is_refused_without_the_flag_the_package_or_the_permission(string $remove, string $reason): void
    {
        [$kind, $name] = explode(':', $remove, 2);

        match ($kind) {
            'flag' => $this->flags = array_values(array_diff($this->flags, [$name])),
            'module' => $this->modules = array_values(array_diff($this->modules, [$name])),
            default => $this->permissions = array_values(array_diff($this->permissions, [$name])),
        };

        try {
            $this->advisor($this->stock())->advise(self::TENANT, $this->user());
            $this->fail('The advice was not refused.');
        } catch (AdviceRefused $refused) {
            $this->assertSame($reason, $refused->reason);
        }

        $this->assertSame([], $this->model->requests);
        $this->assertSame([], $this->audit);
    }
}
