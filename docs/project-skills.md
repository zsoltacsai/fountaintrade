# Projekt-skillek

A skill egy `SKILL.md` fájl (YAML front matter: `name`, `description`), amelyet az ügynök a témához betölt. **A forrás a `.ai/skills/<név>/SKILL.md`**; csak ezt szerkeszd. Ha az ügynök a skilleket nem tölti be magától, olvasd el közvetlenül a megfelelő fájlt.

| Skill | Mikor kell |
|---|---|
| [`ft-module-scaffold`](../.ai/skills/ft-module-scaffold/SKILL.md) | új modul: mappaszerkezet, `module.json`, Composer path-csomag, provider, útvonal, fordítás, teszt, modul-`AGENTS.md` sablon |
| [`ft-module-boundaries`](../.ai/skills/ft-module-boundaries/SKILL.md) | más modul, az `App` réteg vagy közös esemény érintése; phpat-szabályok; szerződés-igény |
| [`ft-tenancy`](../.ai/skills/ft-tenancy/SKILL.md) | bérlői adat (`tenant_id`, `BelongsToTenant`, `TenantContext`, sorfeladat, fájl, elkülönítési teszt) |
| [`ft-migrations`](../.ai/skills/ft-migrations/SKILL.md) | migráció: modulonként, táblaelőtag, háromkiadásos expand–contract (contract mappa, `UnusedSince`, online DDL, átmásolás), MariaDB, utf8mb4 |
| [`ft-i18n`](../.ai/skills/ft-i18n/SKILL.md) | felhasználói szöveg, fordítás (en, hu), nyelvkód, `Intl` formázás |
| [`ft-security`](../.ai/skills/ft-security/SKILL.md) | vezérlő, űrlap, válasz, naplózás, titok, fájl, külső rendszer; biztonsági átnézés |
| [`ft-testing`](../.ai/skills/ft-testing/SKILL.md) | tesztírás és -futtatás Dockerben, PHPUnit 12, szerződéses teszt, jelentés |
| [`ft-handoff`](../.ai/skills/ft-handoff/SKILL.md) | munkamenet eleje és vége, átadási napló, commit, PR, `CI Gate` |
| [`ft-feature-flags`](../.ai/skills/ft-feature-flags/SKILL.md) | új vagy félkész funkció flag mögé, flag felvétele, kapcsolása, törlése; flag és bérlői beállítás különbsége |
| [`ft-billing`](../.ai/skills/ft-billing/SKILL.md) | a Billing modul: előfizetés-állapotgép, entitlement-szinkron, fizetési szolgáltató és webhook szabályai, teszt-mód, PCI, szeletek (B1…B12) |
| [`ft-private-invoicing-api`](../.ai/skills/ft-private-invoicing-api/SKILL.md) | a rejtett számlázó-API hívása vagy módosítása: tokenkezelés ügynöknek, sandbox/éles, rejtettség, útmutató-karbantartás |
| [`ft-pos-offline`](../.ai/skills/ft-pos-offline/SKILL.md) | a Kassza offline PWA: eszköz-párosítás, UUID-idempotencia, eszközönkénti nyugtaszám, 12 órás korlát, ütközés-szabályok, szinkron-API |
| [`ft-channel-connector`](../.ai/skills/ft-channel-connector/SKILL.md) | csatorna-csatlakozó (motor-modul) írása vagy a Channels mag módosítása: `ChannelConnector`, képességek, kívánt állapotú kimenő szinkron, jelzés és újraolvasás, titokszabályok, szerződéses tesztkészlet |
| [`ft-permissions`](../.ai/skills/ft-permissions/SKILL.md) | jogosultság, Gate/Policy, szerepkör, szinkronizálás, a `docs/permissions.md` mátrix |

A szakmai skillek (`ft-money`, `ft-invoicing-provider`, `ft-nav` stb., a terv 20. pontja) az adott hullám előtt készülnek. Külső skill csak a terv 20. pontjának szabályai szerint vehető át; a „Kizárva” listán szereplők semmilyen formában nem.

Szerepkör-ellenőrzőlisták: [`.ai/roles/`](../.ai/roles/README.md) (ütközéskor az `AGENTS.md`, a DoD és az `ft-*` skillek az irányadók).
