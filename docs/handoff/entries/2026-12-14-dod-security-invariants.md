### 2026-12-14, Fejlesztés, DoD: új biztonsági invariánsok (P10g–P10j, F10) és a jóváhagyás rögzítése
- Készült: a `docs/definition-of-done.md` állapota „Jóváhagyva (Zsolt, 2026-12-14)”; a P10 alá négy új sor: P10g kimenő kérés (SSRF), P10h versenyhelyzet (bérlői zár), P10i felső korlátok, P10j adat életciklusa; új F10 (LLM-biztonság, az AI-csatorna C20–C28); a PR-sablon P10 sora és az `.ai/roles/appsec-ai-auditor.md` (új 5. szakasz, a review fókusza) és az `.ai/roles/ai-engineer.md` (új 4. szakasz) kiegészítve; az F1–F9 hivatkozás F1–F10-re igazítva két tervdokumentumban.
- Döntés: Zsolt jóváhagyta (2026-12-14, az operátor szálán át). Tartós DoD-változás, ezért külön `docs:` PR (DoD 5. pont).
- Megjegyzés: külön „QA-brief sablon” nincs a tárban; a QA/review fókusza a PR-sablonban és a `.ai/roles/` ellenőrzőlistáiban él, ezeket bővítettük.
- Kipróbálva: `docker compose run --rm --no-deps ci lint`. Csak dokumentáció és sablon változott; kód nem.
- Nincs kipróbálva: a teljes `ci` (a CI futtatja); az új pontok még egyetlen meglévő kódra sincsenek visszamenőleg ellenőrizve (a meglévő modulok megfelelése külön feladat).
