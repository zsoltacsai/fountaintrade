<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tenancy;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Authorization\RoleAssignmentException;
use FountainTrade\Core\Authorization\TenantRoleManager;
use FountainTrade\Core\Contracts\Entitlements\LimitExceeded;
use FountainTrade\Core\Contracts\Entitlements\QuotaGate;
use FountainTrade\Core\Contracts\I18n\LocaleRegistry;
use FountainTrade\Core\Contracts\I18n\LocaleResolver;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantMembershipStatus;
use FountainTrade\Core\Events\TenantInvitationAccepted;
use FountainTrade\Core\Events\TenantInvitationCreated;
use FountainTrade\Core\Events\TenantInvitationResent;
use FountainTrade\Core\Events\TenantInvitationRevoked;
use FountainTrade\Core\Mail\TenantInvitationMail;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Models\TenantInvitation;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

final readonly class TenantInvitationService
{
    public function __construct(
        private TenantContext $tenantContext,
        private ManagesTenantContext $tenantContextManager,
        private LocaleResolver $localeResolver,
        private LocaleRegistry $locales,
        private TenantRoleManager $roles,
        private QuotaGate $quota,
        private ConfigRepository $config,
    ) {}

    /**
     * @return list<string>
     */
    public function assignableRoles(User $inviter): array
    {
        return array_values($this->roles->assignableRoles($inviter)->pluck('name')->map(static fn (mixed $name): string => (string) $name)->all());
    }

    public function create(User $inviter, string $email, string $role): TenantInvitation
    {
        $tenantId = $this->tenantContext->currentTenantId();

        if ($tenantId === null || $tenantId === '' || ! $this->tenantContext->exists($tenantId)) {
            throw MissingTenantContext::forModel(TenantInvitation::class);
        }

        $tenant = Tenant::query()->find($tenantId);

        if (! $tenant instanceof Tenant) {
            throw MissingTenantContext::forModel(TenantInvitation::class);
        }

        if (! in_array($role, $this->assignableRoles($inviter), true)) {
            throw ValidationException::withMessages([
                'role' => [__('core::roles.errors.role_not_assignable')],
            ]);
        }

        $normalizedEmail = Str::lower(trim($email));

        if ($tenant->users()->where('email', $normalizedEmail)->exists()) {
            throw ValidationException::withMessages([
                'email' => [__('core::invitations.errors.already_member')],
            ]);
        }

        $rawToken = bin2hex(random_bytes(32));
        $ttlDaysConfig = config('core_tenancy.invitations.ttl_days', 7);
        $ttlDays = max(1, is_numeric($ttlDaysConfig) ? (int) $ttlDaysConfig : 7);

        try {
            /** @var array{invitation: TenantInvitation, replaced: list<int>} $created */
            $created = $this->quota->within(
                'users',
                fn (): int => $this->activeMemberCount($tenant) + $this->pendingInvitationCount($normalizedEmail),
                function () use ($normalizedEmail, $role, $rawToken, $inviter, $ttlDays): array {
                    $pending = TenantInvitation::query()
                        ->where('email', $normalizedEmail)
                        ->whereNull('accepted_at');

                    $replaced = array_values($pending->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all());

                    $pending->delete();

                    return [
                        'invitation' => TenantInvitation::create([
                            'email' => $normalizedEmail,
                            'role' => $role,
                            'token_hash' => TenantInvitation::hashToken($rawToken),
                            'invited_by' => $inviter->id,
                            'expires_at' => now()->addDays($ttlDays),
                        ]),
                        'replaced' => $replaced,
                    ];
                },
            );
        } catch (LimitExceeded) {
            throw ValidationException::withMessages([
                'email' => [__('core::invitations.errors.user_limit_reached')],
            ]);
        }

        $invitation = $created['invitation'];
        $emailHash = TenantInvitation::hashEmail($normalizedEmail);

        Event::dispatch(new TenantInvitationCreated(
            invitationId: $invitation->id,
            tenantId: $invitation->tenant_id,
            invitedBy: $inviter->id,
            role: $invitation->role,
            occurredAt: CarbonImmutable::now(),
            emailHash: $emailHash,
        ));

        if ($created['replaced'] !== []) {
            Event::dispatch(new TenantInvitationResent(
                invitationId: $invitation->id,
                replacedInvitationIds: $created['replaced'],
                tenantId: $invitation->tenant_id,
                resentBy: $inviter->id,
                role: $invitation->role,
                emailHash: $emailHash,
                occurredAt: CarbonImmutable::now(),
            ));
        }

        Mail::to($normalizedEmail)->locale($this->invitationLocale($normalizedEmail, $tenantId, $inviter))->send(new TenantInvitationMail(
            tenantName: $tenant->name,
            role: $role,
            acceptUrl: route('invitations.show', ['token' => $rawToken]),
            expiresAt: $invitation->expires_at,
        ));

        return $invitation;
    }

    private function invitationLocale(string $email, string $tenantId, User $inviter): string
    {
        return User::query()->where('email', $email)->first()?->preferredLocale()
            ?? $this->localeResolver->forTenant($tenantId)
            ?? $inviter->preferredLocale()
            ?? $this->locales->defaultLocale();
    }

    public function resolvePending(#[SensitiveParameter] string $token): TenantInvitation
    {
        $invitation = TenantInvitation::findByToken($token);

        if (! $invitation instanceof TenantInvitation) {
            throw InvitationException::notFound();
        }

        if ($invitation->isAccepted()) {
            throw InvitationException::alreadyAccepted();
        }

        if ($invitation->isExpired()) {
            throw InvitationException::expired();
        }

        return $invitation;
    }

    public function accept(
        #[SensitiveParameter] string $token,
        ?User $authenticatedUser = null,
        ?string $name = null,
        #[SensitiveParameter] ?string $password = null,
        bool $legalAccepted = false,
    ): User {
        $resolved = $this->resolvePending($token);

        /** @var array{user: User, invitation: TenantInvitation} $outcome */
        $outcome = DB::transaction(function () use ($resolved, $authenticatedUser, $name, $password, $legalAccepted): array {
            Tenant::query()->whereKey($resolved->tenant_id)->lockForUpdate()->first();

            $invitation = TenantInvitation::withoutTenantScope()
                ->lockForUpdate()
                ->find($resolved->id);

            if (! $invitation instanceof TenantInvitation) {
                throw InvitationException::notFound();
            }

            if ($invitation->isAccepted()) {
                throw InvitationException::alreadyAccepted();
            }

            if ($invitation->isExpired()) {
                throw InvitationException::expired();
            }

            $user = $this->resolveAcceptor($invitation, $authenticatedUser, $name, $password, $legalAccepted);

            $this->tenantContextManager->runAs($invitation->tenant_id, function () use ($invitation, $user): void {
                $tenant = Tenant::query()->findOrFail($invitation->tenant_id);

                try {
                    $role = $this->roles->role($invitation->role);
                } catch (RoleAssignmentException) {
                    throw InvitationException::roleUnavailable();
                }

                $inviter = User::query()->find($invitation->invited_by);

                if (! $inviter instanceof User
                    || ! $this->roles->isActiveMember($tenant->id, $inviter)
                    || ! $this->roles->canAssign($inviter, $role)) {
                    throw InvitationException::inviterNoLongerAllowed();
                }

                $join = function () use ($tenant, $user, $role, $inviter, $invitation): void {
                    $tenant->users()->syncWithoutDetaching([
                        $user->id => [
                            'status' => TenantMembershipStatus::Active->value,
                            'joined_at' => now(),
                        ],
                    ]);

                    $this->roles->assign($user, $role, $inviter);

                    $invitation->forceFill(['accepted_at' => now()])->save();
                };

                if ($tenant->users()->whereKey($user->id)->exists()) {
                    $join();

                    return;
                }

                try {
                    $this->quota->within('users', fn (): int => $this->activeMemberCount($tenant), $join);
                } catch (LimitExceeded) {
                    throw InvitationException::userLimitReached();
                }
            });

            return ['user' => $user, 'invitation' => $invitation];
        });

        Event::dispatch(new TenantInvitationAccepted(
            invitationId: $outcome['invitation']->id,
            tenantId: $outcome['invitation']->tenant_id,
            userId: $outcome['user']->id,
            role: $outcome['invitation']->role,
            occurredAt: CarbonImmutable::now(),
        ));

        return $outcome['user'];
    }

    private function pendingInvitationCount(string $inviteeEmail): int
    {
        return TenantInvitation::query()
            ->whereNull('accepted_at')
            ->where('expires_at', '>', now())
            ->where('email', '!=', $inviteeEmail)
            ->count();
    }

    private function activeMemberCount(Tenant $tenant): int
    {
        return $tenant->users()->wherePivot('status', TenantMembershipStatus::Active->value)->count();
    }

    public function revoke(TenantInvitation $invitation, User $actor): void
    {
        if ($invitation->isAccepted()) {
            throw InvitationException::alreadyAccepted();
        }

        $invitationId = $invitation->id;
        $tenantId = $invitation->tenant_id;
        $emailHash = TenantInvitation::hashEmail($invitation->email);

        $invitation->delete();

        Event::dispatch(new TenantInvitationRevoked(
            invitationId: $invitationId,
            tenantId: $tenantId,
            revokedBy: $actor->id,
            occurredAt: CarbonImmutable::now(),
            emailHash: $emailHash,
        ));
    }

    private function resolveAcceptor(
        TenantInvitation $invitation,
        ?User $authenticatedUser,
        ?string $name,
        #[SensitiveParameter] ?string $password,
        bool $legalAccepted,
    ): User {
        if ($authenticatedUser !== null) {
            if (Str::lower($authenticatedUser->email) !== Str::lower($invitation->email)) {
                throw InvitationException::emailMismatch();
            }

            $attributes = $this->requiresLegalAcceptance($authenticatedUser)
                ? $this->legalAcceptance($legalAccepted)
                : [];

            if ($authenticatedUser->email_verified_at === null) {
                $attributes = [...$attributes, 'email_verified_at' => now(), 'registration_expires_at' => null];
            }

            if ($attributes !== []) {
                $authenticatedUser->forceFill($attributes)->save();
            }

            return $authenticatedUser;
        }

        $existingUser = User::query()
            ->where('email', Str::lower($invitation->email))
            ->first();

        if ($existingUser instanceof User) {
            throw InvitationException::authenticationRequired();
        }

        if ($name === null || trim($name) === '' || $password === null || $password === '') {
            throw ValidationException::withMessages([
                'name' => [__('validation.required', ['attribute' => 'name'])],
                'password' => [__('validation.required', ['attribute' => 'password'])],
            ]);
        }

        $consent = $this->legalAcceptance($legalAccepted);

        try {
            $user = User::create([
                'name' => trim($name),
                'email' => Str::lower($invitation->email),
                'password' => $password,
                ...$consent,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw InvitationException::authenticationRequired();
        }

        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    public function requiresLegalAcceptance(User $user): bool
    {
        return $user->terms_accepted_at === null
            || $user->privacy_accepted_at === null
            || $user->terms_version !== $this->legalVersion('terms_version')
            || $user->privacy_version !== $this->legalVersion('privacy_version');
    }

    /**
     * @return array{terms_accepted_at: CarbonImmutable, terms_version: string, privacy_accepted_at: CarbonImmutable, privacy_version: string}
     */
    private function legalAcceptance(bool $legalAccepted): array
    {
        if (! $legalAccepted) {
            throw ValidationException::withMessages([
                'terms_accepted' => [__('validation.accepted', ['attribute' => __('validation.attributes.terms_accepted')])],
                'privacy_accepted' => [__('validation.accepted', ['attribute' => __('validation.attributes.privacy_accepted')])],
            ]);
        }

        $acceptedAt = CarbonImmutable::now();

        return [
            'terms_accepted_at' => $acceptedAt,
            'terms_version' => $this->legalVersion('terms_version'),
            'privacy_accepted_at' => $acceptedAt,
            'privacy_version' => $this->legalVersion('privacy_version'),
        ];
    }

    private function legalVersion(string $key): string
    {
        $value = $this->config->get('core_tenancy.legal.'.$key, '2026-11');

        return is_string($value) && $value !== '' ? $value : '2026-11';
    }
}
