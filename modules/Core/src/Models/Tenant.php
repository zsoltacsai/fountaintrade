<?php

declare(strict_types=1);

namespace FountainTrade\Core\Models;

use App\Models\User;
use FountainTrade\Core\Contracts\Tenancy\TenantStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string $country_code
 * @property string $currency_code
 * @property TenantStatus $status
 * @property array<string, mixed>|null $settings
 * @property array<string, string>|null $secrets
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Collection<int, User> $users
 * @property-read Collection<int, TenantInvitation> $invitations
 * @property-read TenantProfile|null $profile
 * @property-read TenantEntitlement|null $entitlement
 */
#[Fillable(['name', 'slug', 'country_code', 'currency_code', 'status', 'settings'])]
#[Hidden(['secrets'])]
final class Tenant extends Model
{
    use SoftDeletes;

    protected $table = 'tenants';

    /** @var array<string, mixed> */
    protected $attributes = [
        'country_code' => 'HU',
        'currency_code' => 'HUF',
        'status' => TenantStatus::Active->value,
    ];

    protected static function booted(): void
    {
        self::creating(static function (self $tenant): void {
            $slug = $tenant->getAttribute('slug');

            if (! is_string($slug) || trim($slug) === '') {
                $tenant->slug = self::generateUniqueSlug($tenant->name);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TenantStatus::class,
            'settings' => 'array',
            'secrets' => 'encrypted:array',
        ];
    }

    /**
     * @return BelongsToMany<User, $this, TenantUser>
     */
    /**
     * @return HasOne<TenantEntitlement, $this>
     */
    public function entitlement(): HasOne
    {
        return $this->hasOne(TenantEntitlement::class);
    }

    /**
     * @return BelongsToMany<User, $this, TenantUser, 'pivot'>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'core_tenant_user', 'tenant_id', 'user_id')
            ->using(TenantUser::class)
            ->withPivot(['status', 'joined_at'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<TenantInvitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(TenantInvitation::class, 'tenant_id');
    }

    /**
     * @return HasOne<TenantProfile, $this>
     */
    public function profile(): HasOne
    {
        return $this->hasOne(TenantProfile::class, 'tenant_id');
    }

    public function setSecret(string $key, #[SensitiveParameter] string $value): void
    {
        $secrets = $this->secrets ?? [];
        $secrets[$key] = $value;
        $this->secrets = $secrets;
    }

    public function secret(string $key): ?string
    {
        return $this->secrets[$key] ?? null;
    }

    public function hasSecret(string $key): bool
    {
        $value = $this->secrets[$key] ?? null;

        return is_string($value) && $value !== '';
    }

    public function forgetSecret(string $key): void
    {
        $secrets = $this->secrets ?? [];
        unset($secrets[$key]);
        $this->secrets = $secrets === [] ? null : $secrets;
    }

    private static function generateUniqueSlug(string $name): string
    {
        $base = Str::slug($name);

        if ($base === '') {
            $base = 'tenant';
        }

        $base = Str::limit($base, 175, '');
        $candidate = $base;
        $suffix = 2;

        while (self::withTrashed()->where('slug', $candidate)->exists()) {
            $candidate = $base.'-'.$suffix;
            $suffix++;
        }

        return $candidate;
    }
}
