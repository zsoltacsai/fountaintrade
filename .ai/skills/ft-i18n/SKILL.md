---
name: ft-i18n
description: "FountainTrade: többnyelvűség (en, hu). Kulcs-alapú fordítás, modulonkénti lang mappa, új kulcs mindkét nyelvre, nyelvkód engedélylistával, szám-, pénz- és dátumformázás Intl-lel, mit nem fordítunk. Használd minden felhasználónak látszó szöveg, e-mail, értesítés, hibaüzenet, nyelvválasztás vagy formázás írásakor."
---

# Többnyelvűség

A forrás a terv 7. pontja (`docs/fountaintrade-plan.md`). Indulási nyelvek: **angol (`en`) és magyar (`hu`)**, tartalék nyelv az angol. A támogatott nyelvek listája a `config/locales.php` (név, `intl` területi kód, irány, dátum- és számformátum); a Core szerződései: `Contracts\I18n\{LocaleRegistry, LocaleResolver, IntlFormatter, TranslationCatalog}` (1.6).

## Kulcs-alapú fordítás

- A kulcs jelentést ír le, nem a szöveget: `catalog::products.title`, nem `__('Products')`.
- Modulonként: `modules/<Modul>/lang/en/<fájl>.php` és `modules/<Modul>/lang/hu/<fájl>.php`, a provider tölti be a modul nevével mint névtérrel (`$this->loadTranslationsFrom(..., 'catalog')`).
- Közös szövegek: `lang/en.json`, `lang/hu.json` (a terv szerint), szintén kulccsal (`"common.save": "Save"`).
- **Új kulcs mindig mindkét nyelvre**, ugyanabban a commitban. Hiányzó magyar fordítást ne hagyj angol szöveggel „ideiglenesen”; ha nem tudod a jó fordítást, jelezd a jelentésben.

```php
return [
    'title' => 'Termékek',
    'created' => ':name termék létrehozva.',
    'count' => '{0} Nincs termék|{1} :count termék|[2,*] :count termék',
];
```

```php
__('catalog::products.created', ['name' => $product->name]);
trans_choice('catalog::products.count', $count, ['count' => $count]);
```

- Helyőrző `:name` formában; szöveget ne fűzz össze darabokból (a szórend nyelvenként eltér).
- E-mail sablon, értesítés, nyugta, súgó és felhasználói hibaüzenet is fordítandó.
- Levél és értesítés a **címzett nyelvén** megy, nem a kérés nyelvén: a `User` a `HasLocalePreference`-t valósítja meg (`preferredLocale()` a `users.locale`, ha támogatott), a Laravel ezt a sorba tett értesítésnél is a küldéskor alkalmazza. A Laravel saját levélszövegei (jelszó-visszaállítás, e-mail-megerősítés, a levél fejléce és lábléce) mondat-kulcsként vannak a `lang/en.json` és `lang/hu.json` fájlban.
- Validációs és keretrendszer-üzenetek: `lang/<nyelv>/validation.php`, `auth.php`, `passwords.php`, `pagination.php` (a `lang:publish` kimenete, megjegyzés nélkül, `declare(strict_types=1)`-gyel). A gyakori mezőnevek magyarul a `validation.attributes` alatt; új mezőnél ide is vedd fel. Ezeknek a kulcsait a keretrendszer használja, ezért az `ft:i18n:check` nem jelzi őket nem használtnak, de a két nyelv egyezését és a helyőrzőket ellenőrzi.
- **Magyar: tegezés (döntve, 2026-11-28, Zsolt).** A felület, a levelek, az értesítések és a validációs üzenetek is tegeznek. A hangnem barátságos, de üzleti: nincs szleng, felkiáltójel csak köszönésben. Az „Ön” és a magázó igealak nem használható; a gombfelirat főnévi vagy személytelen.

  | Hely | Így | Nem így |
  |---|---|---|
  | gomb | „Mentés”, „Meghívó küldése”, „Jelszó visszaállítása” | „Mentse el” |
  | űrlapsúgó | „Add meg az e-mail-címed és a jelszavad.” | „Adja meg az e-mail-címét…” |
  | hibaüzenet | „A meghívó elfogadásához jelentkezz be a meghívott e-mail-címmel.” | „Kérjük, jelentkezzen be…” |
  | megerősítés | „Biztosan törlöd a fiókodat?” | „Biztosan törli a fiókját?” |
  | levél | „Szia! Meghívást kaptál a(z) :tenant munkaterületre.” | „Üdvözöljük! Meghívást kapott…” |
  | validáció | „A(z) :attribute mező kitöltése kötelező.” (személytelen) | „Kérjük, töltse ki…” |

  Az `ft:i18n:check` a `hu` szövegekben jelzi a gyakori magázó alakokat („Ön” és ragozott alakjai, „kérjük”, „adja meg”, „kattintson”, „próbálja”, „erősítse” stb.). A birtokos és harmadik személyű alakokat („fiókja”, „kapott”) nem ismeri fel, mert ezek a tegező szövegben is előfordulnak harmadik személyben; ezeket az átnézés során kell kiszűrni.
- Fiók nélküli címzett (pl. meghívott) levelének nyelve: a meglévő fiók nyelve, ennek hiányában a bérlő nyelve (`LocaleResolver::forTenant()`), majd a küldő nyelve, végül az alapértelmezés; a `Mail::to(...)->locale($locale)` állítja be.
- **Hiányzó kulcs ellenőrzés:** `docker compose run --rm --no-deps app php artisan ft:i18n:check` (a CI `lint` lépése futtatja). Elbukik, ha egy kulcs valamelyik nyelvből hiányzik (gyökér `lang/<nyelv>.json`, `lang/<nyelv>/*.php`, `modules/*/lang/...`), vagy ha az `app/`, `routes/`, `resources/` és a modulok `src/`, `routes/`, `resources/` mappájában szereplő `__('...')`, `trans('...')`, `t('...')` hívás kulcsa egyik nyelvben sincs meg. Szintén hiba: az üres fordítás, a nyelvenként eltérő helyőrző (`:name`, `{name}`), a nem használt kulcs (pontos vagy `::`-os kulcs, amely sem hívásban, sem szó szerinti szövegként, sem dinamikus mintában nem szerepel; a mondat-kulcsokra ez nem vonatkozik), és minden támogatott nyelvhez kötelező a `locale.<kód>` kulcs. A ``t(`status.${state}`)`` alakú hívás mintaként számít: a `status.` kezdetű kulcsok használtnak számítanak.

## Nyelvkód engedélylistával

- A nyelvválasztás sorrendje (`RequestLocaleResolver`, a `SetLocale` middleware hívja a `web` csoportban): útvonal `{locale}` paramétere → felhasználó `users.locale` → munkamenet `locale` → bérlő (`settings.locale`, majd az ország `default_locale`) → böngésző (`Accept-Language`, q-érték szerint) → `config('locales.default')`. A felhasználó nyelve független a bérlő országától.
- Nyelvváltás: `POST /locale` (`locale.update`, `UpdateLocaleRequest`), bejelentkezve a `users.locale`-ba is ment, vendégnél csak a munkamenetbe; a profilűrlap `locale` mezője ugyanezt az engedélylistát használja.
- A nyelvkódot **mindig engedélylistával** ellenőrizd, mielőtt `App::setLocale()`-ba, fájlútba, cache-kulcsba vagy URL-be kerül. Kérésből jövő nyelvkóddal fájlt betölteni (`include`, `require`, `file_get_contents`) tilos (útvonal-bejárás).

```php
$request->validate(['locale' => ['required', Rule::in(app(LocaleRegistry::class)->supportedCodes())]]);
```

- Új nyelv = egy bejegyzés a `config/locales.php` `supported` listájában, plusz `lang/<nyelv>.json` és minden modul `lang/<nyelv>/` mappája; az `ft:i18n:check` jelzi a hiányzó kulcsokat.

## Formázás `Intl`-lel

A PHP `intl` kiterjesztés az image-ben van. Számot, pénzt, dátumot kézzel ne formázz (`number_format`, `date('Y.m.d')`).

```php
$formatter = app(IntlFormatter::class);
$formatter->formatNumber(1234.5, 'hu', 2, 2);
$formatter->formatCurrency(Money::ofMinor(1990, 'HUF'));
$formatter->formatDate($date, timezone: 'Europe/Budapest');
```

A bérlőhöz tartozó időpontot a Core `TenantTimezone` szerződés időzónájával formázd (`$formatter->formatDateTime($at, timezone: app(TenantTimezone::class)->current())`); a tárolás UTC marad.

A `locale` paraméter nélkül az aktív nyelvet (`App::getLocale()`) használja; nem támogatott nyelvre `UnsupportedLocale` kivételt dob.

A pénznem a bérlő pénzneme vagy a bizonylat devizája, nem a nyelvből következik. Pénzt belül egész számként, a legkisebb egységben tárolunk (`ft-money`, később); a formázás csak megjelenítéskor történik.

## Mit nem fordítunk

- A NAV XML-t, a számlázók (Számlázz.hu, Billingo) felé menő mezőket, a számla jogszabályi szövegeit (a számla nyelve külön választható, ahol a számlázó támogatja).
- Azonosítókat: jogosultságkulcs (`catalog.manage`), eseménynév, útvonalnév, táblanév, beállításkulcs, enum-érték, API-mezőnév.
- Naplóüzenetet: angolul, fordítás nélkül, titok nélkül (`ft-security`).

## Frontend

- A Vue ugyanazokból a fordítófájlokból kapja a szótárat: a `vite-i18n.ts` plugin (`virtual:ft-i18n`) build időben nyelvenként külön, lustán betöltött modult készít (a modulkulcsok `<modul>::<fájl>.<kulcs>` alakban).
- Az aktív nyelv az `i18n` Inertia shared propból jön (`locale`, `fallbackLocale`, `intlLocale`, `locales`).
- Komponensben: `const { t, formatNumber, formatCurrency, formatDate, switchLocale } = useI18n();`, `t('common.save')`, `t('core::i18n.updated')`. Nyers felületi szöveg nem kerül a sablonba.
- Pénz a frontenden is a legkisebb egységben érkezik, a `Money` JSON-jával együtt (`{ amount, currency, fractionDigits }`): `formatCurrency(money)`. A tizedesjegyek száma a szerverről jön (`Currency`), a kliensen nincs pénznem-lista; a formázás decimális szövegből történik, ezért a 2^53 feletti összeg sem pontatlan (ha a JSON-ban szövegként érkezik).
- A `vite-i18n.ts` a PHP-fordítófájlokat a `php` paranccsal olvassa be (`php -r`), ezért a frontend build (`npm run build`, `npm run dev`) csak olyan környezetben fut, ahol a `php` elérhető: a `dev` image-ben és a rá épülő `assets` lépcsőben ez teljesül, a gazdagépen nem.
- Nyelvváltó: `components/LocaleSwitcher.vue`.
