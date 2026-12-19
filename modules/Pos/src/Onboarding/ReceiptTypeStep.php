<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Onboarding;

use App\Models\User;
use FountainTrade\Core\Contracts\Onboarding\OnboardingStep;
use FountainTrade\Pos\Receipts\DocumentKind;
use FountainTrade\Pos\Settings\PosSettings;
use FountainTrade\Pos\Settings\PosSettingsAudit;
use Illuminate\Validation\Rule;

final readonly class ReceiptTypeStep implements OnboardingStep
{
    public const string KEY = 'receipt';

    public function __construct(private PosSettings $settings, private PosSettingsAudit $audit) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function order(): int
    {
        return 30;
    }

    public function title(): string
    {
        return __('pos::onboarding.receipt.title');
    }

    public function description(): string
    {
        return __('pos::onboarding.receipt.description');
    }

    public function permission(): string
    {
        return 'pos.settings.manage';
    }

    public function module(): string
    {
        return 'pos';
    }

    public function feature(): ?string
    {
        return null;
    }

    public function settingsRoute(): string
    {
        return 'pos.settings.edit';
    }

    public function isRelevant(): bool
    {
        return true;
    }

    public function current(): array
    {
        return ['document_kind' => $this->settings->documentKind()->value];
    }

    public function options(): array
    {
        return ['document_kinds' => array_map(static fn (DocumentKind $kind): string => $kind->value, DocumentKind::cases())];
    }

    public function rules(): array
    {
        return ['document_kind' => ['required', 'string', Rule::enum(DocumentKind::class)]];
    }

    public function apply(User $actor, array $input): void
    {
        $kind = DocumentKind::from((string) $input['document_kind']);
        $useReceiptName = $kind === DocumentKind::Receipt;

        if ($this->settings->set(PosSettings::USE_RECEIPT_NAME, $useReceiptName)) {
            $this->audit->record([PosSettings::USE_RECEIPT_NAME => $useReceiptName], $actor->id);

            return;
        }

        $this->audit->recordUnchanged([PosSettings::USE_RECEIPT_NAME => $useReceiptName], $actor->id);
    }
}
