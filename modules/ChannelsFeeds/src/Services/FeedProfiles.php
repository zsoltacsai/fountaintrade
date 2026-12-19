<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Services;

use FountainTrade\ChannelsFeeds\InvalidFeedOperation;
use FountainTrade\ChannelsFeeds\Models\FeedProfile;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use Illuminate\Support\Facades\Auth;

final readonly class FeedProfiles
{
    public const string FORMAT_GOOGLE_MERCHANT = 'google_merchant';

    public const string FORMAT_META_CSV = 'meta_csv';

    public const string FORMAT_PEPITA_XML = 'pepita_xml';

    public const int MAX_SHIPPING_DELAY_DAYS = 365;

    public const array EXTENSIONS = [
        self::FORMAT_GOOGLE_MERCHANT => 'xml',
        self::FORMAT_META_CSV => 'csv',
        self::FORMAT_PEPITA_XML => 'xml',
    ];

    public const int BRAND_LIMIT = 100;

    public const int MAX_ADDITIONAL_IMAGES = 9;

    public const int LIMIT = 10;

    public const int NAME_LIMIT = 120;

    public const int TOKEN_BYTES = 24;

    public function __construct(
        private FeedGate $gate,
        private AuditLog $audit,
    ) {}

    /**
     * @return list<FeedProfileSummary>
     */
    public function list(): array
    {
        $tenantId = $this->gate->authorize(FeedGate::VIEW);

        return array_values(FeedProfile::query()
            ->where('tenant_id', $tenantId)
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(static fn (FeedProfile $profile): FeedProfileSummary => new FeedProfileSummary(
                $profile->id,
                $profile->name,
                $profile->format,
                $profile->locale,
                $profile->currency_code,
                $profile->only_in_stock,
                $profile->enabled,
                $profile->scope,
                $profile->default_brand,
                $profile->token_rotated_at,
                $profile->shipping_delay_days,
                $profile->additional_image_template,
                $profile->additional_image_count,
            ))
            ->all());
    }

    /**
     * @throws InvalidFeedOperation
     */
    public function create(string $name, string $locale, string $currencyCode, string $linkTemplate, string $imageTemplate, bool $onlyInStock = false, string $scope = FeedProfile::SCOPE_ALL, string $format = self::FORMAT_GOOGLE_MERCHANT, ?string $defaultBrand = null, ?int $shippingDelayDays = null, ?string $additionalImageTemplate = null, int $additionalImageCount = 0): FeedProfileCreated
    {
        $tenantId = $this->gate->authorize(FeedGate::MANAGE);

        $name = trim($name);
        $currencyCode = strtoupper(trim($currencyCode));
        $this->validate($name, $locale, $currencyCode, $linkTemplate, $imageTemplate);

        if (! array_key_exists($format, self::EXTENSIONS)) {
            throw InvalidFeedOperation::because('invalid_format');
        }

        $brand = $defaultBrand === null ? null : FeedText::clean($defaultBrand, self::BRAND_LIMIT);

        if ($defaultBrand !== null && trim($defaultBrand) !== '' && ($brand === '' || mb_strlen(trim($defaultBrand)) > self::BRAND_LIMIT)) {
            throw InvalidFeedOperation::because('invalid_brand');
        }

        if ($shippingDelayDays !== null && ($format !== self::FORMAT_PEPITA_XML || $shippingDelayDays < 0 || $shippingDelayDays > self::MAX_SHIPPING_DELAY_DAYS)) {
            throw InvalidFeedOperation::because('invalid_delay');
        }

        $additionalImageTemplate = $additionalImageTemplate === null || trim($additionalImageTemplate) === '' ? null : trim($additionalImageTemplate);

        if ($additionalImageCount < 0 || $additionalImageCount > self::MAX_ADDITIONAL_IMAGES || ($additionalImageCount > 0) !== ($additionalImageTemplate !== null) || ($additionalImageTemplate !== null && $format === self::FORMAT_META_CSV) || ($additionalImageTemplate !== null && ! $this->validAdditionalTemplate($additionalImageTemplate))) {
            throw InvalidFeedOperation::because('invalid_additional_images');
        }

        if (! in_array($scope, [FeedProfile::SCOPE_ALL, FeedProfile::SCOPE_SELECTED], true)) {
            throw InvalidFeedOperation::because('invalid_scope');
        }

        if (FeedProfile::query()->where('tenant_id', $tenantId)->count() >= self::LIMIT) {
            throw InvalidFeedOperation::because('profile_limit_reached');
        }

        if (FeedProfile::query()->where('tenant_id', $tenantId)->where('name', $name)->exists()) {
            throw InvalidFeedOperation::because('name_taken');
        }

        $token = $this->newToken();

        $profile = FeedProfile::query()->create([
            'tenant_id' => $tenantId,
            'name' => $name,
            'format' => $format,
            'locale' => $locale,
            'currency_code' => $currencyCode,
            'link_template' => $linkTemplate,
            'image_template' => $imageTemplate,
            'default_brand' => $brand === '' ? null : $brand,
            'shipping_delay_days' => $shippingDelayDays,
            'additional_image_template' => $additionalImageTemplate,
            'additional_image_count' => $additionalImageCount,
            'only_in_stock' => $onlyInStock,
            'scope' => $scope,
            'enabled' => true,
            'token_hash' => hash('sha256', $token),
            'token_rotated_at' => now(),
        ]);

        $this->record('created', $profile);

        return new FeedProfileCreated($profile->id, $this->urlFor($token, $format), $this->stockUrlFor($token, $format));
    }

    /**
     * @throws InvalidFeedOperation
     */
    public function rotate(int $profileId): FeedProfileCreated
    {
        $tenantId = $this->gate->authorize(FeedGate::MANAGE);
        $profile = $this->load($tenantId, $profileId);
        $token = $this->newToken();

        $profile->forceFill(['token_hash' => hash('sha256', $token), 'token_rotated_at' => now(), 'full_fetched_at' => null, 'full_max_product_id' => null])->save();
        $this->record('rotated', $profile);

        return new FeedProfileCreated($profile->id, $this->urlFor($token, $profile->format), $this->stockUrlFor($token, $profile->format));
    }

    /**
     * @throws InvalidFeedOperation
     */
    public function setEnabled(int $profileId, bool $enabled): void
    {
        $tenantId = $this->gate->authorize(FeedGate::MANAGE);
        $profile = $this->load($tenantId, $profileId);

        if ($profile->enabled === $enabled) {
            return;
        }

        $profile->forceFill(['enabled' => $enabled])->save();
        $this->record($enabled ? 'enabled' : 'disabled', $profile);
    }

    /**
     * @throws InvalidFeedOperation
     */
    public function delete(int $profileId): void
    {
        $tenantId = $this->gate->authorize(FeedGate::MANAGE);
        $profile = $this->load($tenantId, $profileId);

        $profile->delete();
        $this->record('deleted', $profile);
    }

    private function load(int $tenantId, int $profileId): FeedProfile
    {
        return FeedProfile::query()
            ->where('tenant_id', $tenantId)
            ->where('id', $profileId)
            ->first() ?? throw InvalidFeedOperation::because('feed_not_found');
    }

    private function newToken(): string
    {
        return bin2hex(random_bytes(self::TOKEN_BYTES));
    }

    private function urlFor(string $token, string $format): string
    {
        return route($format === self::FORMAT_META_CSV ? 'channels.feeds.show_csv' : 'channels.feeds.show', ['token' => $token]);
    }

    private function stockUrlFor(string $token, string $format): ?string
    {
        return $format === self::FORMAT_PEPITA_XML ? route('channels.feeds.stock', ['token' => $token]) : null;
    }

    private function validAdditionalTemplate(string $template): bool
    {
        return strlen($template) <= 500 && preg_match('#^https://[^\s{}]+(?:\{(?:sku|n)\}[^\s{}]*)*$#', $template) === 1;
    }

    private function validate(string $name, string $locale, string $currencyCode, string $linkTemplate, string $imageTemplate): void
    {
        if ($name === '' || mb_strlen($name) > self::NAME_LIMIT) {
            throw InvalidFeedOperation::because('invalid_name');
        }

        if (! in_array($locale, ['hu', 'en'], true)) {
            throw InvalidFeedOperation::because('invalid_locale');
        }

        if (preg_match('/^[A-Z]{3}$/', $currencyCode) !== 1) {
            throw InvalidFeedOperation::because('invalid_currency');
        }

        foreach ([$linkTemplate, $imageTemplate] as $template) {
            if (strlen($template) > 500 || preg_match('#^https://[^\s{}]+(?:\{sku\}[^\s{}]*)?$#', $template) !== 1) {
                throw InvalidFeedOperation::because('invalid_template');
            }
        }

        if (! str_contains($linkTemplate, '{sku}')) {
            throw InvalidFeedOperation::because('invalid_template');
        }
    }

    private function record(string $action, FeedProfile $profile): void
    {
        $this->audit->record(new AuditEntry(
            action: 'channels.feed.'.$action,
            tenantId: $profile->tenant_id,
            actorId: Auth::id() === null ? null : (int) Auth::id(),
            subjectType: 'channels_feed_profile',
            subjectId: $profile->id,
            context: ['name' => $profile->name, 'format' => $profile->format],
        ));
    }
}
