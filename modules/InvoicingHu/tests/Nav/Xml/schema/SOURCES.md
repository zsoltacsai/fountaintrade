# A rögzített NAV-sémák forrása

A fájlok a NAV Online Számla 3.0 hivatalos XSD-i, változtatás nélkül, a letöltött bájtokkal egyezően. A `NavSchemaPinTest` az SHA-256 lenyomatukat ellenőrzi, ezért módosításuk vagy frissítésük tudatos döntés: új lenyomat, új forrás-bejegyzés és külön `docs:` commit kell hozzá.

Letöltés dátuma: 2026-12-16.

| Fájl | Forrás | Verzió | SHA-256 |
|---|---|---|---|
| `invoiceData.xsd` | `https://raw.githubusercontent.com/nav-gov-hu/Online-Invoice/master/src/schemas/nav/gov/hu/OSA/invoiceData.xsd` | a tár `master` ágán; a fájl utolsó módosítása: `74c70529d3`, 2020-12-01; a legutóbbi kiadási címke: `API-2.0` | `e9053b21904c406adb8fce87cb83361f888247e6cd6409eac4aa651de7a86c1d` |
| `invoiceBase.xsd` | `https://raw.githubusercontent.com/nav-gov-hu/Online-Invoice/master/src/schemas/nav/gov/hu/OSA/invoiceBase.xsd` | ugyanaz a tár és ág | `49362a6ede64afcfeba1c5c3726f6216e3a8cd1dbad0c071b85811759ad4acc9` |
| `invoiceApi.xsd` | `https://raw.githubusercontent.com/nav-gov-hu/Online-Invoice/master/src/schemas/nav/gov/hu/OSA/invoiceApi.xsd` | ugyanaz a tár és ág; a fájl utolsó módosítása: `74c70529d3`, 2020-12-01 (letöltve 2026-12-17, OI10) | `268c923298fea89832699c509d57fbe3b28d1b2956322294cffc9840dd78e656` |
| `common.xsd` | `https://raw.githubusercontent.com/nav-gov-hu/Common/common-1.0.0/schemas/src/main/resources/xsd/hu/gov/nav/schemas/NTCA/1.0/common/common.xsd` | `common-1.0.0` címke, a fájl fejléce: „v1.0 RC4 2023/02/10” | `0ad7a99292d9b5c967d0cf1f37ceafd9945ac456b534963c7c72a6e7bb42971c` |

A `nav-online-invoice.xsd` saját összekötő séma (nem NAV-fájl): a három hivatalos sémát `schemaLocation`-nel importálja, mert a hivatalos fájlok importjainak nincs `schemaLocation`-jük, ezért a PHP DOM sémaellenőrzője egyenként nem tudja összekötni őket.

## Licenc

Mindkét forrás-tár (`nav-gov-hu/Online-Invoice`, `nav-gov-hu/Common`) gyökerében azonos `LICENCE.md` van (git blob `d200e1ee6831e5350be24a820f00e09fe5e646f6`): **MIT licenc**, „Copyright (c) 2019 Nemzeti Adó - és Vámhivatal”, kétnyelvű (magyar és angol) szöveggel. A GitHub ezt „Other / NOASSERTION”-ként jelzi, mert a fájl két nyelven tartalmazza ugyanazt a szöveget; tartalmilag a szokásos MIT licenc, amely díjmentesen engedi a másolást, módosítást, terjesztést és értékesítést. Egyetlen feltétele, hogy a szerzői jogi nyilatkozatot és az engedélyezési szöveget a másolatokhoz mellékeljük: ezt a [`LICENCE-NAV.md`](LICENCE-NAV.md) teljesíti (az angol rész szó szerint). A sémafájlok nem módosítottak, ezért a tárban tarthatók és a tesztekben használhatók. Ha a sémát később a futó kódba is bevennénk, a `LICENCE-NAV.md` mellékelése akkor is kötelező marad. Ez a leírás a licenc szövegének olvasata, nem jogi vélemény; a TD21 szerinti jogi átnézés ezt is lefedheti.

Az `invoiceApi.xsd` (a küldési boríték és a lekérdezések sémája) az OI10-zel került be; a borítékot és a lekérdezéseket a tesztek ezzel ellenőrzik.
