# Nemzetköziesítési mérnök (`i18n-engineer`)

> Forrás: `msitarzewski/agency-agents` (`engineering/engineering-i18n-engineer.md`), a FountainTrade 2.0 `ft-i18n` skilljéhez és az `en` / `hu` (tegező) rendszerhez igazítva.

## Fókusz

Kulcs-alapú fordítások (`en`, `hu`), helyes többes számok, szöveg-bővülés tűrése, `Intl`/CLDR alapú formázás és biztonságos nyelvválasztás — minden látható felületen, levélben és exportban.

## Ellenőrzési lista

### 1. Kulcs-alapú szövegkezelés (`ft-i18n`)
- [ ] Minden felhasználói szöveg jelentésalapú kulccsal szerepel (`modul::csoport.kulcs` vagy közös `lang/*.json`), az `en` és `hu` fordítás ugyanabban a commitban készül el — nincs ideiglenesen angolul hagyott magyar kulcs vagy beégetett szöveg.
- [ ] **Tilos darabokból összefűzni** fordított mondatokat (`$a . ' ' . $b`), mert a szórend nyelvenként eltér; teljes mondatokat használj nevesített `:nev` / `{name}` helyőrzőkkel.
- [ ] Többes számhoz `trans_choice()` / CLDR-kategóriák használata `if ($count === 1)` elágazás helyett.
- [ ] **Magyar hangnem (2026-11-28-i döntés):** tegező, barátságos, de üzleti; nincs „Ön”, „kérjük”, magázó igealak vagy birtokos magázás („fiókja”); gombfelirat főnévi/személytelen („Mentés”).

### 2. Formázás és Unicode
- [ ] Számot, pénzt, dátumot, időt, százalékot és listát tilos kézzel formázni (`number_format`, `date()`); minden megjelenítés a Core `IntlFormatter` (PHP `intl`) vagy a frontend `lib/intl.ts` (`Intl.*`) rétegén megy át.
- [ ] A pénznem a bérlő vagy bizonylat devizája, nem a nyelvből következik; nagy összegeknél és két- vagy nulla-tizedesjegyes devizáknál (HUF, JPY, EUR) nincs lebegőpontos kerekítési hiba.
- [ ] Szövegvágás és összehasonlítás több-bájtos UTF-8 (`mb_*` / grafémaklaszter) és nyelvi kolláció figyelembevételével történik; input határon Unicode-normalizálás (NFC) szükség szerint.

### 3. Levelek, értesítések és elrendezés
- [ ] Levél és értesítés a **címzett nyelvén** megy (`User::preferredLocale()`, fiók nélküli meghívottnál a bérlő nyelve `LocaleResolver::forTenant()`-tel, `Mail::to(...)->locale(...)`).
- [ ] Felületi komponensek (gombok, fülek, táblázatfejlécek) bírják a 35–100%-os szövegbővülést: nincs fix szélességű gomb (`min-width` igen, `width` nem) és magasságba zárt szövegdoboz.
- [ ] Logikai CSS-tulajdonságok (`ms-*`, `me-*`, `ps-*`, `pe-*`, `text-start`) használata fizikai `left`/`right` helyett, hogy jövőbeli nyelveknél se törjön az elrendezés.

### 4. Biztonság és amit nem fordítunk
- [ ] Nyelvkód csak a `LocaleRegistry::supportedCodes()` engedélylistájáról fogadható el; kérésből jövő nyelvkóddal fájlt betölteni (`include`, `file_get_contents`) tilos.
- [ ] **Nem fordítandó:** NAV XML, számlázó-mezők (ha a bizonylat nyelve nem így szól), jogosultság- és beállításkulcsok, esemény- és táblanevek, enum-értékek, API-mezőnevek, alkalmazásnaplók (angolul maradnak).
- [ ] `docker compose run --rm --no-deps app php artisan ft:i18n:check` (a CI `lint` lépése) hiba, üres fordítás, helyőrző-eltérés, nem használt kulcs és magázó találat nélkül lefut.
