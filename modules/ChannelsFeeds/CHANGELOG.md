# ChannelsFeeds – változásnapló

> **Archívum.** Ez a fájl változatlan archívum, új sor nem kerül ide (a CI ellenőrzi). Az új változás külön fájl: `modules/ChannelsFeeds/changelog.d/<téma>.md`; a szabály: [`docs/handoff/README.md`](../../docs/handoff/README.md). Összefésült nézet: `bash scripts/handoff-log-build.sh --changelog ChannelsFeeds`.

## 2.1.0

- További képek a feed-profilon (`additional_image_template`, `additional_image_count`): Google `g:additional_image_link`, Pepita további `Photo` elemek; a Meta kizáró ok a feloldott márkanévre épül.
- Kategória-útvonal a feedekben: Google `g:product_type` (`Gyökér > Ág > Levél`), a Pepita `Categories` a gyökértől a levélig sorolja a kategóriákat.
- Csatorna-áttekintő forrás (`FeedChannelStatusSource`), `FeedSelections::rowsFor`; a modul mostantól a `channels` modultól függ (szerződés-import).
- Feed-kezelés: oldal és JSON-végpontok a profilokhoz (`/app/channels/feeds`: lista, létrehozás, új cím, engedélyezés/tiltás, törlés), a feed-cím egyszeri megjelenítése (Inertia flash), jelszó-megerősítés a létrehozáshoz, forgatáshoz és törléshez, hu/en fordítás; a csatorna-cím (a profil neve) is megtisztul az érvénytelen XML-karakterektől.
- M2/Feed: kimenő termékfeed a bérlő katalógusából (`google_merchant`: RSS 2.0, `g:` névtér), titkos, forgatható feed-URL-lel (csak a hash tárolódik), bérlőnkénti profilokkal (hu/en, pénznem, hivatkozás- és képsablon); a `channels.feeds` flag mögött, alapból KI. Az Árukereső saját formátuma nincs benne (a hivatalos specifikáció nem érhető el).
- Meta katalógus (CSV) feed-formátum: profil-formátum választó (`google_merchant` / `meta_csv`), `MetaCsvWriter`, `.csv` feed-cím, profil-szintű alapértelmezett márka (`default_brand`), új kizáró ok: `meta_needs_brand_or_gtin`; a lapozó/szűrő logika közös (`FeedItemStream`).
- Pepita XML feed-formátum (`pepita_xml`): teljes és készletfeed egy profilon, két címmel (`{token}.xml`, `{token}/stock.xml`), stabil `vd-{id}` azonosító, szállítási idő mező (`shipping_delay_days`), a készletfeed csak a legutóbbi teljes letöltés előtti termékeket adja (`full_fetched_at`, `full_max_product_id`); Pepita-specifikus kizáró okok (`pepita_missing_description`, `pepita_missing_category`, `pepita_missing_vat`); nem validált éles Pepitán.
- Hibalista a feed terméklistáján: soronként a kimaradás oka és a javítási tanács (hiányzó ár, pénznem, cikkszám, készlet, vonalkód), „javítandó termékek" szűrő és számláló; a diagnózis és a feed ugyanazt a szabályt használja (`FeedItemFactory::diagnose`).
- Termékenkénti márka a Google, Meta és Pepita feedben (a profil alapértelmezett márkája tartalék); a Meta kizáró ok a termék saját márkáját is elfogadja.
- Termékkijelölés a feedhez: profilonkénti `scope` (`all` / `selected`), kategória-szabály és termékenkénti kivétel / hozzáadás (`channels_feed_selections`), terméklista-oldal (`/app/channels/feeds/{id}/products`) szűréssel, lapozással, tömeges „a szűrésnek megfelelő mind" művelettel, visszavonással és a feedbe kerülő / kimaradó termékek számlálójával; a feed-cím másolása gombbal.
- Akciós ár és érvényesség a feedekben: saját tábla (`channels_feed_promotions`), soronkénti szerkesztés a feed termékoldalán, Google `g:sale_price` (+ érvényességi idő), Meta `sale_price` oszlopok, Pepita `DiscountedPrice`.
