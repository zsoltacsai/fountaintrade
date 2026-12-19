<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Ai\Proposals\ProposalStatus;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $user_id
 * @property int|null $conversation_id
 * @property string $action
 * @property array<string, mixed> $payload
 * @property string $payload_hash
 * @property ProposalStatus $status
 * @property CarbonImmutable $expires_at
 * @property int|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $failure_reason
 * @property int|null $result_id
 * @property string $request_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class ActionProposal extends Model
{
    use BelongsToTenant;

    protected $table = 'ai_action_proposals';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'encrypted:array',
            'status' => ProposalStatus::class,
            'expires_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
