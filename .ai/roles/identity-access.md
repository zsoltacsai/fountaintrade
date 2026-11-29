# Azonosítás és hozzáférés-kezelés (`identity-access`)

> Forrás: `msitarzewski/agency-agents` (`engineering/engineering-identity-access-engineer.md`), a FountainTrade 2.0 Fortify + Passkeys + `spatie/laravel-permission` (csapat = bérlő) architektúrájához igazítva (`ft-permissions`, `ft-tenancy`, `ft-security`).

## Fókusz

Szabványos hitelesítés (Fortify, 2FA, WebAuthn/passkey, jövőbeli OAuth/OIDC integrációk), munkamenet-biztonság, bérlőszintű jogosultságok és támadásbiztos fiók-visszaállítás.

## Ellenőrzési lista

### 1. Hitelesítés és szabványok
- [ ] Soha nem írunk saját kriptográfiát, egyedi tokenformátumot vagy saját jelszó-hashelést: a Fortify és a Laravel szabványos primitívjeit (`Hash`, Argon2id/bcrypt, aláírt URL-ek, WebAuthn) használjuk.
- [ ] Jövőbeli külső OAuth2/OIDC integrációnál kötelező: Authorization Code + PKCE (`S256`), pontos `redirect_uri` engedélylista, egyszer használatos `state` és `nonce`, `alg` engedélylista (soha `none`).
- [ ] Fiók-összekapcsolás (pl. meghívó vagy külső belépés meglévő e-mailhez) során nincs csendes fiókátvétel: hitelesítés / megerősítés kötelező.

### 2. Munkamenet és sütik (`ft-security`)
- [ ] A munkamenet-süti `HttpOnly`, `SameSite=Lax` (élesben `Secure`); `localStorage`-ba hitelesítési token vagy munkamenet-azonosító nem kerül.
- [ ] Bejelentkezéskor, jelszóváltáskor és jogosultsági/bérlőváltáskor munkamenet-regenerálás (`session()->regenerate()`), kilépéskor teljes érvénytelenítés.
- [ ] Jelszó-visszaállítás, e-mail-megerősítés és meghívó-tokenek: rövid élettartamú, egyszer használatos tokenek, felhasználói enumeráció nélkül („ha létezik a fiók…”), érzékeny műveleteknél (pl. tulajdonosátadás) jelszó-megerősítéssel (`password.confirm`).

### 3. Bérlő-elkülönítés és jogosultságok (`ft-tenancy`, `ft-permissions`)
- [ ] A kliens soha nem autoritatív: a `tenant_id` a munkamenetből (`TenantContext`) jön, soha nem kérésből, fejlécből vagy űrlapból; minden művelet szerveroldali Policy/Gate alatt fut.
- [ ] Szerepkör-kiosztás csak a `TenantRoleManager`-en át történik (nem közvetlen `assignRole`/`syncRoles`), így a szint-tartalmazás, az utolsó tulajdonos zárolása, az audit-esemény (`RoleAssigned`/`RoleRevoked`) és a cache-ürítés mindig lefut.
- [ ] `owner` szerepkörhöz kötelező a megerősített 2FA (`RequireOwnerTwoFactor`). A `platform` guard (`PlatformAdministration`) teljesen elkülönül a bérlői jogosultságoktól.
- [ ] A `docs/permissions.md` mátrixa és a modul `tests/Authorization/PermissionMatrixTest.php` tesztje minden jogosultságra teljes.

### 4. Naplózás, korlátozás és hibaágak
- [ ] Minden belépési, sikertelen belépési, zárolási, jelszó-visszaállítási, meghívási és szerepkör-változási esemény naplózódik/auditálódik — **érzékeny adat (jelszó, token, TOTP-titok, visszalépőkód) nélkül** (`#[\SensitiveParameter]`).
- [ ] Rate limiter minden auth- és érzékeny végponton (`login`, `two-factor`, `passkeys`, `password-reset`, `registration`, `pos-pin`), 429-es teszttel (`RateLimitTest`).
- [ ] Tesztelendő hibaágak: lejárt/újrajátszott/visszavont token, lefokozott vagy kilépett meghívó, más bérlő erőforrása (404), jogosulatlan szerep (403).
