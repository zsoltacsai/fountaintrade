# Jogi átnézés: kérdéslista az adatvédelmi alapokhoz (7a. szakasz)

Állapot: 2026-12-09. Ügyvédnek továbbítható; a részletek: [`data-protection.md`](data-protection.md) (5., 6., 11. pont), [`legal-todo.md`](legal-todo.md), [`data-retention.md`](data-retention.md). A szövegek forrása `resources/legal/{hu,en}/`, a jogrendszeri adatok `modules/Core/config/privacy-regimes.php`. Minden szöveg „tervezet”, amíg a `config/legal.php` `reviewed` értéke `false`; nem jogi tanács.

## A. Jóváhagyásra váró szövegek

| # | Szöveg (hu, en) | Mit kérünk |
|---|---|---|
| 1 | ÁSZF (csak hu) | átnézés; angol változat kell-e |
| 2 | Adatkezelési tájékoztató (platform) | jogalapok, megőrzési idők, adatfeldolgozók, panaszjog |
| 3 | Süti-tájékoztató | kategóriák, jogalap, az opt-in alapérték |
| 4 | Adatfeldolgozói szerződés (DPA) és az EU / UK / US melléklet | GDPR 28. cikk szerinti teljesség, SCC- és UK Addendum-hivatkozás, CCPA „service provider” kikötések |
| 5 | Bérlői sablonok (S10): vásárlói adatkezelési tájékoztató, 30. cikk nyilvántartás, válaszlevelek | hogy a bérlő a kitöltött sablont ténylegesen használhatja-e, és mit kell hozzátennie |

## B. Eldöntendő kérdések

**DPA és adattovábbítás**
1. A DPA 5.2. pontja 48 órás incidens-bejelentést vállal (a GDPR 33. cikk (2): „indokolatlan késedelem nélkül”). Vállalható-e, vagy másik határidő / kifejezés kell?
2. Al-adatfeldolgozók: általános vagy konkrét előzetes engedély, értesítési idő és kifogási jog legyen a szerződésben?
3. A felelősség a Fő szerződés 12. pontja szerint alakul. Kell-e a DPA-ra külön korlát?
4. EGT-n kívüli továbbítás: melyik eszköz (SCC modul, az USA-ban adatvédelmi keret vagy SCC), UK Addendum; hogyan szerepeljen a tájékoztatóban?
5. USA-bérlők: elég-e a „szolgáltatói feltételek” (CCPA/CPRA) melléklet; mely államok szabályai kellenek még a Kalifornián túl (a rendszer csak az állam-jelzőt tárolja, a tartalom tájékoztató)?

**Megőrzés és törlés**
6. Számviteli megőrzés: 8 év (Sztv. 169. §) a számlákra, eladásokra, bevételezésekre, pénztár-, készlet- és NAV-adat bizonylatokra. Mindegyikre vonatkozik-e, és mettől számít? A rendszer óvatosan a naptári év elejére kerekít (legfeljebb egy évvel később anonimizál). Elfogadható?
7. A határidő után a személyes pillanatkép (vevőnév, megjegyzés, készítő) ürül, az összeg és dátum marad. Ez „törlésnek” / anonimizálásnak megfelel-e? A munkaterület végleges eltávolítása a számviteli idő után történik; addig korlátozott hozzáféréssel marad.
8. Nem magyar számviteli idők nincsenek megerősítve (csak HU megerősített); a nem HU munkaterületet a rendszer addig nem anonimizálja. Melyik országra kell előre válasz?
9. Nem számviteli idők jogalapja és hossza: audit napló 365 nap, hozzáférési napló 730, hozzájárulási napló 730 (jogi kötelezettség?), értesítések 90 / 365, hibás sorfeladat 14, próba-igénylések ujjlenyomata 24 hónap (jogos érdek), ÁSZF-elfogadás igazolása 5 év, kapcsolati üzenet 2 év.
10. Mentések: a törölt adat a mentés megőrzési ideje alatt bennmarad. Elég-e ezt a tájékoztatóban rögzíteni?

**Érintetti jogok és sütik**
11. Határidők: EU / UK 30 + 60 nap, USA 45 + 45 nap (a rendszer ezekkel számol és emlékeztet). Helyesek-e, és mi legyen az azonosítás és az elutasítás (nyilvánvalóan megalapozatlan, túlzó, jogi megőrzés) szabálya?
12. Sütik: minden jogrendszerben szigorú opt-in a nyilvános oldalon, USA-bérlőnél opt-out és a Global Privacy Control tiszteletben tartása. Helyes-e, és „feltétlenül szükséges” az, amit annak sorolunk?
13. A regisztrációkor a NAV-ból lekérdezett cégadatról és a platform saját adatkezeléséről (munkatársak, kapcsolattartók) elég-e az adatkezelési tájékoztató? Az e-mailes nyugta (POS) vevő-e-mail-címe hozzájárulással megy, az eladáshoz nem tárolódik, a függő offline ütközésben legfeljebb 14 napig marad: megfelelő-e a jogalap és a tájékoztatás?

**Bérlői sablonok és üzemeltetés**
14. A platform adhat-e ilyen sablont felelősségkizárással (tervezet-sáv, „nem jogi tanács”)? Kell-e szerződéses kikötés az ÁSZF-ben?
15. A 30. cikk szerinti nyilvántartás kisvállalkozásnál (250 fő alatt) mikor kötelező; a sablon bevallottan csak a rendszerben kezelt adatokat fedi.
16. Adatvédelmi tisztviselő kijelölése a platformnál szükséges-e?

## C. A tulajdonos teendői (nem jogi kérdés)

- A `config/legal.php` helyőrzői: `provider.legal_name`, `.address`, `.tax_number`, `.registration`, `.phone`, `email.provider` és `invoicing.provider`; a `hosting.provider` Hostman LTD (Ciprus), a `hosting.location` `Németország`, a `payment.provider` `Stripe`. A Hostman bérlői adatokra vonatkozó DPA-ja még nincs meg (kérdés az ügyvédnek és a Tulajdonosnak).
- A NAIH-adatok évenkénti ellenőrzése; az `@vendolum.com` e-mail-cím, ha lesz.
- Jóváhagyás után: `legal.reviewed = true`, a dokumentumverziók emelése (a DPA-é az újraelfogadást is kiváltja), az ÁSZF és a tájékoztató elfogadási verziójának (`core_tenancy.legal.*_version`) együtt léptetése.
