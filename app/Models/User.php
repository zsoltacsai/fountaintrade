<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\UserFactory;
use FountainTrade\Core\Contracts\I18n\LocaleRegistry;
use FountainTrade\Core\Contracts\Notifications\NotificationCenter;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string|null $locale
 * @property string|null $timezone
 * @property Carbon|null $terms_accepted_at
 * @property string|null $terms_version
 * @property Carbon|null $privacy_accepted_at
 * @property string|null $privacy_version
 * @property Carbon|null $newsletter_consent_at
 * @property Carbon|null $email_verified_at
 * @property Carbon|null $registration_expires_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property int|null $two_factor_last_used_step
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, Model> $tenants
 *
 * @method BelongsToMany<Model, $this> tenants()
 */
#[Fillable([
    'name',
    'email',
    'phone',
    'password',
    'locale',
    'timezone',
    'terms_accepted_at',
    'terms_version',
    'privacy_accepted_at',
    'privacy_version',
    'newsletter_consent_at',
])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_last_used_step', 'remember_token'])]
class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    public function preferredLocale(): ?string
    {
        $locale = $this->locale;

        if ($locale === null || ! app(LocaleRegistry::class)->isSupported($locale)) {
            return null;
        }

        return $locale;
    }

    /**
     * @return MorphMany<Model, $this>
     */
    public function notifications(): MorphMany
    {
        /** @var class-string<Model> $model */
        $model = app(NotificationCenter::class)->notificationModel();

        return $this->morphMany($model, 'notifiable')->latest();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'registration_expires_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'privacy_accepted_at' => 'datetime',
            'newsletter_consent_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_used_step' => 'integer',
        ];
    }
}
