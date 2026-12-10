### 2026-12-10, Claude, Core: 2FA-követelmény szerződés, tag 2FA-visszaállítás, audit (`feat/totp-2fa-enrollment`)
- Készült: lásd a rendszerszintű bejegyzést (`docs/handoff/entries/2026-12-10-totp-two-factor-enrollment.md`) és a leírást (`docs/security/two-factor.md`): `Contracts\Authorization\TwoFactorRequirement` (additív szerződés), `RequireOwnerTwoFactor` → `RequireTwoFactor`, `MemberTwoFactorReset`, `TwoFactorRecoveryCodeUsed`/`TwoFactorLockedOut`/`TwoFactorReset` események, hét új `auth.two_factor.*` audit-művelet.
- Szerződésváltozás: additív (új szerződés és három új esemény); phpat-szabály nem változott.
- QA: a tag 2FA-visszaállítása a `remember_token`-t törli, a már bejelentkezett munkameneteket nem érvényteleníti (nincs olcsó, a meglévő Redis munkamenet-tárral járható út; lejáratig élnek), lásd `docs/security/two-factor.md`.
- Nincs kipróbálva: a tagok oldali visszaállító ablak böngészőben.
