### 2026-12-12, Claude, Core: bérlői adatvédelmi sablonok és az angol tájékoztató (`feat/data-protection-templates`)
- Készült: `Contracts\Legal\TenantPrivacyTemplates`; `Legal\{TenantPrivacyTemplateDocuments, TenantLegalDetails}`; `Http\Controllers\PrivacyTemplateController`; útvonalak `core.tenant-settings.privacy-templates.{index,download}`, `core.privacy-requests.response-letters`; `lang/{en,hu}/templates.php`; `resources/legal/{hu,en}/templates/*.md`, `resources/legal/en/adatkezelesi-tajekoztato.md`; `config/legal.php` (három dokumentum, `controller.*`, `request.*`); a DPA a `TenantLegalDetails`-t használja.
- Szerződésváltozás: additív (lásd a rendszerszintű bejegyzést).
- Kipróbálva: `modules/Core/tests/Legal/TenantPrivacyTemplatesTest.php`, `PrivacyTemplatesPageTest.php`, `MarkdownLegalDocumentsTest.php`. Nincs kipróbálva: lásd a rendszerszintű bejegyzést.
- Következő: jogi felülvizsgálat, `legal.reviewed`.
