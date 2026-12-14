---
name: ft-channel-connector
description: FountainTrade Channels csatlakozók - új piactér- vagy webshop-motor írása a ChannelConnector felületre, képességek, kívánt állapotú kimenő szinkron, jelzés majd újraolvasás, titokszabályok, szerződéses tesztkészlet. Használd, ha csatlakozót vagy a Channels magot módosítod.
---

# Csatorna-csatlakozó

A forrás: `docs/modules/Channels/design.md` (4. pont), a szeletek: `slices.md`, a döntések: `owner-decisions.md`. A mag **platformfüggetlen**: a platform sajátosságai a motor-modulban (`channels-woocommerce`, később más) és a `ConnectorCapabilities` válaszában élnek, a magba platformspecifikus mezőnév vagy végpont nem kerül.

## Felület

- A motor-modul a `Channels\Contracts\ChannelConnector`-t valósítja meg, és a szolgáltatójában a `ConnectorRegistry`-be regisztrálja a kulcsával (`[a-z0-9-]`, legfeljebb 32 karakter, megegyezik a `key()` értékével). A motor **állapotmentes**: nincs táblája, nem ütemez, nem dönt újrapróbálásról; ezt a mag végzi a `PushResult` és a `ConnectorFailure` alapján.
- A motor-modul csak a `Channels\Contracts`-ot és a Core-t használja (phpat). A Catalog, az Inventory és a Customers hívása a mag dolga.
- `capabilities()`: kötegméret, támogatott mezőcsoportok, van-e webhook, bruttó vagy nettó árat vár, egész készlet, az aláírás tartalmaz-e időbélyeget vagy nonce-ot, ad-e revíziót, tud-e metaadatot tárolni és keresni. Amit a mag a képességből eldönthet, azt ne a platform nevéből döntse.

## Szabályok

1. **Kívánt állapot, nem eseménysor** (kimenő): a küldés abszolút értéket visz (`PUT` jellegű), az ismétlés ártalmatlan; a tételenkénti eredmény (`ok`, `retryable`, `rejected` hibakóddal) a `PushResult`-ban jön, egy tétel ne bukassa a köteget.
2. **Jelzés, majd újraolvasás** (bejövő): a webhook törzséből nem dolgozunk; a `verifyWebhook()` a nyers törzsön, állandó idejű összehasonlítással ellenőriz, az aktuális és az átfedő titokkal; hibás aláírásnál `null`.
3. **Hibák:** a hálózati és protokollhibák `ConnectorFailure` (`ConnectorFailureReason`), a válasz törzse és a kérés fejlécei nélkül; 429-nél a `retryAfterSeconds` kitöltve. A bolt verziója a támogatott minimum alatt `unsupported_version`.
4. **Titok:** a `ConnectionAccess` nem sorosítható, a hitelesítő adat nem kerül naplóba, kivételbe, válaszba; a titkot átvevő paraméter `#[SensitiveParameter]`. Kimenő hívás csak a `ConnectionAccess::http()` útján indulhat: a `Connections` egyszer oldja fel és validálja a célcímet (`blocked_address`), az `OutboundTarget` (rögzített IP, nincs átirányítás) az access-ben van, nyers URL nincs.
5. **Idempotens létrehozás:** a termék létrehozása a `publish_key` metaadat szerint keres létrehozás előtt; ugyanaz a kulcs eltérő cikkszámmal tételenként `rejected` (`publish_key_conflict`), nem felülírás.
6. **Flag és csomag:** minden belépési pont (útvonal, feladat, szolgáltatás) a `channels.*` flag, az `entitlement:channels` és a jogosultság mögött; a flag kikapcsolva 404, a feladat nem fut.

## Teszt

Az `AbstractChannelReadContract` (olvasó műveletek) és az `AbstractChannelConnectorContract` (teljes készlet: írás, webhook, rendelés) a `Channels\Contracts\Testing` névtérben van (`modules/Channels/src/Contracts/Testing`, mert a phpat szerint a motor-modul a másik modul `Tests` névterét nem használhatja): a motor-modul tesztje örökli, a kötelező pont a `makeConnector(StoreScenario)` (a teljes készletnél a webhook-segédek is). A kimenő hívás célcímét a Channels validálja és rögzíti (`OutboundTargets`), a motor `ConnectionAccess::http()`-t kap. A hamis csatlakozó (`FakeConnector`) csak a teszt-névtérben él. Valódi bolt nélküli tesztnél a fixture a **mért** válaszokból épül (C2), a CI-ban valódi hívás nincs; ami nincs valódi boltra kipróbálva, arról nem állítjuk, hogy működik.
