<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Import;

interface ImportTarget
{
    public const string TAG = 'core.import.targets';

    public function key(): string;

    public function module(): string;

    public function requiredPermission(): string;

    public function featureFlag(): string;

    /**
     * @return list<ImportField>
     */
    public function fields(): array;

    /**
     * @return list<ImportOption>
     */
    public function options(): array;

    /**
     * @return list<list<string>>
     */
    public function naturalKeys(): array;

    public function plan(ImportRecord $record, ImportContext $context): ImportPlan;

    public function apply(ImportRecord $record, ImportContext $context): ImportResult;

    public function revert(ImportChange $change, ImportContext $context): RevertResult;
}
