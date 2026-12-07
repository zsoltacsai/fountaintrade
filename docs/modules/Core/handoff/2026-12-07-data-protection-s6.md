### 2026-12-07, Claude, Adatvédelmi alapok S6: megőrzési nyilvántartás (`feat/data-protection-retention`)
- Kiindulás: `main` (`3e57015`); a [`docs/data-protection.md`](../../../data-protection.md) S6 szelete (D3, szabályok). Új tábla és migráció nincs.
- Készült: `Contracts\Privacy\RetentionPolicy`/`RetentionRule`/`RetentionRuleSource` (címke) és enumok; a Core szabályai a `config/retention.php`-ban (21 szabály, 10 modul); `ft:retention:report` (`--country`, `--json`, `--strict`); új takarítások: `ft:notifications:prune`, `ft:invitations:prune`, `queue:prune-failed` ütemezve; [`docs/data-retention.md`](../../../data-retention.md).
- Döntések: a számviteli adatnak nincs törlő parancsa (teszt kényszeríti); az `account_lifetime` szabályok az S7/S8-ban futnak kérelemre; a lejárt export és a hozzáférési napló szabálya a saját szeletében kerül be; a szabályok szövege angol, mert nincs UI (a jelentés operátori parancs).
- Szerződésváltozás: additív, Core `Contracts\Privacy\Retention*`; modul nem módosult.
- Rés: a Billing `billing_trial_claims` táblát nem takarítja semmi (a jelentés `gap`-nek jelzi, a Billing feladata).
- Kipróbálva (Docker): `RetentionPolicyTest`, `RetentionReportTest`, `RetentionCleanupTest` (25 teszt, zöld); Pint helyben. A teljes PHPStan/phpat és a teljes tesztkészlet a CI-n.
- Nincs kipróbálva: a takarítások éles adatmennyiségen; a jogalapok és időtartamok jogi jóváhagyása.
- Következő: S4 (a #120 után), S7.
