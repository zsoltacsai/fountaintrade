# ReceiptData modul – részletek

A modul `AGENTS.md`-jéből kiszervezett leírás (lásd [`docs/module-docs.md`](../../module-docs.md)). A rövid, kötelező rész: [`modules/ReceiptData/AGENTS.md`](../../../modules/ReceiptData/AGENTS.md); a napló: [`handoff-log.md`](handoff-log.md).

## Nettó / ÁFA / bruttó bontás (napi előnézet)

- A `BuildReceiptDataPreview` kategóriánként (NAV-kategória × ÁFA-azonosító × a megfeleltetés érvényessége) külön összegzi az eladások (`sale_*`), a módosító bizonylatok (`modifying_*`, visszáru és sztornó, negatív előjellel) és az összes (`total_*`) nettó / ÁFA / bruttó értékét (`*_net_minor`, `*_vat_minor`, `*_gross_minor`), valamint a nap összesített `totalNetMinor` / `totalVatMinor` / `totalGrossMinor` értékét. Minden összeg minor unit (HUF-nál egész forint), egész szám (`VatAmounts`), lebegőpontos érték nincs.
- A bucketet a forrás dönti el (eladás vagy visszáru), nem az összeg előjele.
- A hiányzó NAV-megfeleltetésű kategória is megjelenik az összegeivel (a kategórianév üres), és a `nav_vat_category_mapping` blokkoló jelzi; kivétel nincs.
- Ellenőrzés (`amount_inconsistency` blokkoló): egy tételnél `net + vat ≠ gross`, vagy egy bizonylat tételeinek összege eltér a bizonylat tárolt nettó / ÁFA / bruttó végösszegétől.
- Az összegek szerveroldalon, `Money::format`-tal, az aktív nyelven formázottak (`*_formatted`).

## Döntések

### Kerekítési szabály (2026-12-05)

Az előnézet semmit nem kerekít és nem számol újra. A kategória-összeg a POS által a bizonylatra kiírt, tételenként már kerekített (`VatCalculator::fromNet`, fél felfelé, 0 tizedes) értékek egész számú összege.

- Indok: a vevő kezében lévő nyugta az irányadó bizonylat, a NAV-nak ugyanazt a számot kell látnia. A kategória-nettóból utólag újraszámolt ÁFA eltérhet a kiállított nyugtáktól: 3 × 101 Ft 27%-on tételenként 27, összesen 81; a 303 Ft-ból újraszámolva 82.
- Mivel tételenként `gross = net + vat`, a bruttó tétel, bizonylat, kategória és nap szinten pontosan egyezik.
- Részvisszárunál a POS az utolsó darabnál a maradékot adja, ezért a darabokban visszavett tétel kategória-összege minden komponensben pontosan kinullázódik (teszt: `ReceiptDataVatBreakdownTest`).
- A döntés a „kiállított bizonylat adata a mérvadó, utólagos módosítás csak módosító bizonylattal” elvet követi. **A NAV elvárt kerekítési módját a hivatalos specifikációval a beküldés előtt külön igazolni kell (nincs igazolva).**

### Szerződésváltozás (`ReceiptDataPreview`, 2026-12-05)

Modulon belüli, additív: új `totalNetMinor`, `totalVatMinor` mező; a `vatCategories` sorai új `sale_*`, `modifying_*`, `total_*` `_net_minor` / `_vat_minor` kulcsokat kaptak (a meglévők változatlanok); új blokkoló: `amount_inconsistency`. Más modul nem használja.
