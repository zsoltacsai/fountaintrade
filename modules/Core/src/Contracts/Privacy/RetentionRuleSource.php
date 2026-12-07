<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

interface RetentionRuleSource
{
    public const string TAG = 'core.privacy.retention-rules';

    /**
     * @return list<RetentionRule>
     */
    public function rules(): array;
}
