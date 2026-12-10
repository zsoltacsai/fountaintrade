<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $subscription_id
 * @property string $kind
 * @property string $status
 * @property int|null $scheduled_tenant_id
 * @property Carbon|null $effective_at
 * @property string $source
 * @property int|null $requested_by
 */
#[Fillable(['subscription_id', 'kind', 'status', 'effective_at', 'source', 'requested_by'])]
final class SubscriptionChange extends Model
{
    use BelongsToTenant;

    public const string CANCEL = 'cancel';

    public const string SCHEDULED = 'scheduled';

    public const string APPLIED = 'applied';

    public const string WITHDRAWN = 'withdrawn';

    protected $table = 'billing_subscription_changes';

    public function close(string $status): void
    {
        $this->forceFill(['status' => $status, 'scheduled_tenant_id' => null])->save();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'effective_at' => 'datetime',
        ];
    }
}
