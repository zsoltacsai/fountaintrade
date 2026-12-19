<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Http\Controllers;

use App\Models\User;
use FountainTrade\Ai\Proposals\InvalidProposal;
use FountainTrade\Ai\Proposals\ProposalRefused;
use FountainTrade\Ai\Proposals\ProposalService;
use FountainTrade\Ai\Stock\AdviceRefused;
use FountainTrade\Ai\Stock\FindingKind;
use FountainTrade\Ai\Stock\StockAdvice;
use FountainTrade\Ai\Stock\StockAdvisor;
use FountainTrade\Ai\Stock\StockCorrections;
use FountainTrade\Ai\Stock\StockFinding;
use FountainTrade\Ai\Tools\ToolRunner;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class StockAdviceController
{
    private const string FLASH = 'ai.stock_advice';

    private const int PAGE_FINDINGS = 100;

    private const string CORRECTION_PERMISSION = 'inventory.stock.manage';

    /**
     * @var array<string, string>
     */
    private const array NOTES = [
        'timeout' => 'ai::ai.stock.unavailable.timeout',
        'network' => 'ai::ai.stock.unavailable.network',
        'rate_limited' => 'ai::ai.stock.unavailable.rate_limited',
        'unauthorized' => 'ai::ai.stock.unavailable.unauthorized',
        'bad_request' => 'ai::ai.stock.unavailable.bad_request',
        'server' => 'ai::ai.stock.unavailable.server',
        'invalid_response' => 'ai::ai.stock.unavailable.invalid_response',
        'unavailable_unknown_profile' => 'ai::ai.stock.unavailable.not_configured',
        'unavailable_unknown_driver' => 'ai::ai.stock.unavailable.not_configured',
        'unavailable_not_configured' => 'ai::ai.stock.unavailable.not_configured',
        'unavailable_live_model_disabled' => 'ai::ai.stock.unavailable.live_model_disabled',
        'unavailable_fake_in_production' => 'ai::ai.stock.unavailable.not_configured',
    ];

    /**
     * @var array<string, string>
     */
    private const array ERRORS = [
        'not_found' => 'ai::ai.actions.errors.not_found',
        'feature_disabled' => 'ai::ai.actions.errors.feature_disabled',
        'module_not_entitled' => 'ai::ai.actions.errors.module_not_entitled',
        'permission_denied' => 'ai::ai.actions.errors.permission_denied',
        'state_changed' => 'ai::ai.stock.errors.not_negative',
        'too_many_pending' => 'ai::ai.stock.errors.too_many_pending',
        'unknown_action' => 'ai::ai.actions.errors.unknown_action',
    ];

    public function __construct(
        private StockAdvisor $advisor,
        private StockCorrections $corrections,
        private TenantContext $tenant,
        private FeatureFlags $features,
        private ProductCatalog $products,
        private LocationDirectory $locations,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        $this->authorize();

        $user = $this->user($request);

        try {
            $analysis = $this->advisor->findings($this->tenantId(), $user);
        } catch (AdviceRefused) {
            abort(403);
        }

        $advice = $request->session()->get(self::FLASH);
        $advice = is_array($advice) ? $advice : [];
        $explanations = is_array($advice['explanations'] ?? null) ? $advice['explanations'] : [];
        $unavailable = $advice['unavailable'] ?? null;
        $shown = array_slice($analysis->findings, 0, self::PAGE_FINDINGS);
        $products = $this->products->findMany(array_values(array_unique(array_map(static fn (StockFinding $finding): int => $finding->productId, $shown))));
        $locations = [];

        foreach ($this->locations->all() as $location) {
            $locations[$location->id] = $location->name;
        }

        $canCorrect = $this->canCorrect($user);

        return Inertia::render('ai/Stock', [
            'findings' => array_map(fn (StockFinding $finding): array => [
                'key' => $finding->key(),
                'kind' => $finding->kind->value,
                'severity' => $finding->severity->value,
                'location_id' => $finding->locationId,
                'location_name' => $locations[$finding->locationId] ?? null,
                'product_id' => $finding->productId,
                'product_name' => ($products[$finding->productId] ?? null)?->name,
                'product_sku' => ($products[$finding->productId] ?? null)?->sku,
                'metrics' => $finding->metrics,
                'explanation' => $this->explanation($explanations, $finding),
                'can_correct' => $canCorrect && $finding->kind === FindingKind::NegativeStock,
            ], $shown),
            'total' => count($analysis->findings),
            'truncated' => $analysis->truncated || count($analysis->findings) > count($shown),
            'analysed_pairs' => $analysis->analysedPairs,
            'generated_at' => $analysis->generatedAt->toIso8601String(),
            'explained' => $advice !== [],
            'note' => is_string($unavailable) ? __(self::NOTES[$unavailable] ?? 'ai::ai.stock.unavailable.other') : null,
        ]);
    }

    public function explain(Request $request): RedirectResponse
    {
        $this->authorize();

        try {
            $advice = $this->advisor->advise($this->tenantId(), $this->user($request), app()->getLocale() === 'en' ? 'en' : 'hu');
        } catch (AdviceRefused) {
            abort(403);
        }

        $request->session()->flash(self::FLASH, $this->flash($advice));

        return redirect()->route('ai.stock.index');
    }

    public function correct(Request $request): RedirectResponse
    {
        $this->authorize();

        $data = $request->validate([
            'location_id' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'product_id' => ['required', 'integer', 'min:1', 'max:2147483647'],
        ]);

        try {
            $this->corrections->proposeToZero($this->tenantId(), $this->user($request), (int) $data['location_id'], (int) $data['product_id']);
        } catch (ProposalRefused $exception) {
            throw $this->failure($exception->reason);
        } catch (InvalidProposal) {
            throw $this->failure('state_changed');
        }

        return redirect()->route('ai.actions.index');
    }

    /**
     * @param  array<mixed>  $explanations
     */
    private function explanation(array $explanations, StockFinding $finding): ?string
    {
        $text = $explanations[$finding->key()] ?? null;

        return is_string($text) ? $text : null;
    }

    /**
     * @return array{explanations: array<string, string>, unavailable: string|null}
     */
    private function flash(StockAdvice $advice): array
    {
        return ['explanations' => $advice->explanations, 'unavailable' => $advice->unavailableReason];
    }

    private function canCorrect(User $user): bool
    {
        $context = new FeatureContext($this->tenantId(), $user->id);

        return $this->features->active(ProposalService::FLAG, $context)
            && $this->features->active(ToolRunner::FLAG, $context)
            && Gate::allows(ProposalService::APPROVE_PERMISSION)
            && Gate::allows(self::CORRECTION_PERMISSION);
    }

    private function authorize(): void
    {
        Gate::authorize(StockAdvisor::USE_PERMISSION);
        Gate::authorize(StockAdvisor::VIEW_PERMISSION);
    }

    private function failure(string $reason): ValidationException
    {
        return ValidationException::withMessages([
            'proposal' => __(self::ERRORS[$reason] ?? 'ai::ai.actions.errors.failed'),
        ]);
    }

    private function tenantId(): int
    {
        return (int) $this->tenant->currentTenantId();
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
