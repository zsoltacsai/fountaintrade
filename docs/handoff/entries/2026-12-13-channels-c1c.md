### 2026-12-13, Claude, Channels C1c: felület-váz, jogosultságok, fordítás, skill

- Ág: `module/channels/ui-scaffold`. Új: `/app/channels` áttekintő és súgó oldal (`channels.index`, `channels.help`), 8 jogosultság, hu/en fordítás, oldalsáv-elem, `ft-channel-connector` skill, jogosultsági mátrix teszt a `docs/permissions.md` `## channels` szakaszából.
- A flag (`channels.connections`) és a csomag (`entitlement:channels`) az útvonalon érvényesül; a jogosultság Gate-tel. Szolgáltatási vagy feladat-belépési pont még nincs, ezekre a C3-tól kell ugyanez.
- Eltérés a tervtől: a csomag nélküli bérlő 403-at kap (a Core `entitlement:` middleware viselkedése), nem 404-et; a Core middleware nem változott. Megerősítés kérdés az Architektnek.
- Lefuttatva: `Channels|PermissionMatrix|I18n` szűrésű tesztek (zöld az OverviewTest javítása után), boost (AGENTS.md változatlan, a gyökér 30185 bájt). A teljes helyi CI nem futott.
