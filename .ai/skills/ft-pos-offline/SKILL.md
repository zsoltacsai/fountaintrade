---
name: ft-pos-offline
description: "FountainTrade: a Kassza offline PWA szabályai (POS, terv 16. pont 6. szakasz): eszköz-párosítás és token, kliens-UUID idempotencia, eszközönkénti nyugtaszám (FT-D01-000017), 12 órás korlát, ütközés-szabályok szinkronkor, flagek. Használd az offline sor, a szinkron-API, a service worker, a PWA, a vevőkijelző és a mobil leltár munkájakor."
---

# POS offline

A mérvadó leírás: [`docs/modules/Pos/offline.md`](../../../docs/modules/Pos/offline.md) (a terv `docs/ARCHITEKTURA.md` hivatkozása nem létező fájlra mutat). Munka előtt olvasd el; itt csak a nem sérthető invariánsok vannak.

- A szinkron-API (`/api/v1/pos/*`) csak eszköz-tokennel hívható; a token hash-e tárolt, a bérlő és a telephely a tokenből jön, kliensből soha.
- Minden offline eladás és visszárú kliens-UUID-t visz; a `(tenant_id, client_uuid)` egyedi, az újraküldés a mentett eredményt adja vissza, nem újat hoz létre.
- A nyugtaszám eszközönként folyamatos, lyukmentes; az eszközön az eladással egy tranzakcióban lép. A szerver a hiányt jelöli (`sequence_gap`), az eladást nem dobja el.
- A 12 óra a szerverrel való utolsó érintkezéstől számít; a kliens zárol, a szerver ütközés-sorba teszi a korlát utáni eladást. **Az üzleti tartalom sosem vész el**: elfogadás vagy elvetés a Vezető naplózott döntése.
- Ütközés nem állítja meg a sort; csak az átmeneti hiba. A sor eszközönként FIFO.
- A vevő által fizetett ár nyer; negatív készlet megengedett (jelölve); a lezárt nap nem módosul.
- A szolgáltatás- és kódszintű változásnál a teszt `Carbon::setTestNow`-val vizsgálja a korlátokat, és bérlő-elkülönítési tesztet is ír (más bérlő tokenje, UUID-ja).
