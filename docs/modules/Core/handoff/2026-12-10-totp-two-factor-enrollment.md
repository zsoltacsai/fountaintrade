### 2026-12-10, Claude, Core: 2FA-követelmény szerződés, tag 2FA-visszaállítás, audit (`feat/totp-2fa-enrollment`)
- Készült: lásd a rendszerszintű bejegyzést (`docs/handoff/entries/2026-12-10-totp-two-factor-enrollment.md`) és a leírást (`docs/security/two-factor.md`): `Contracts\Authorization\TwoFactorRequirement` (additív szerződés), `RequireOwnerTwoFactor` → `RequireTwoFactor`, `MemberTwoFactorReset`, `TwoFactorRecoveryCodeUsed`/`TwoFactorLockedOut`/`TwoFactorReset` események, hét új `auth.two_factor.*` audit-művelet.
- Szerződésváltozás: additív (új szerződés és három új esemény); phpat-szabály nem változott.
- Nincs kipróbálva: a tagok oldali visszaállító ablak böngészőben.
