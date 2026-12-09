### 2026-12-09, Claude, Billing AGENTS.md tömörítése (`chore/billing-agents-size`)
- Készült: a `modules/Billing/AGENTS.md` 2656-ról 2350 bájtra rövidült (tartalmi szabály nem esett ki, csak a bevezető, a „Cél” és a „Részletek” szövege tömörödött); a lánc (gyökér + Billing) 32 841-ről 32 535 bájtra csökkent, így a Codex `project_doc_max_bytes` (32 768) alatt van, 233 bájt tartalékkal. A gyökér `AGENTS.md` és a Boost-blokk változatlan.
- Kipróbálva: `sh scripts/check-agents-size.sh` (0 lánc-figyelmeztetés), `sh scripts/check-handoff-log.sh`.
- Nincs kipróbálva: `codex debug prompt-input` (a Codex nincs a gépen futtatva); a teljes CI (a `CI Gate` futtatja).
- Megfigyelés (nem része a PR-nak): a worktree-setup után a `boost.json` a `main`-hez képest új sort kap (`ft-pos-offline` skill), vagyis a `main`-en a generált fájl nincs szinkronban a `.ai/skills` mappával; külön, Architekt-hatáskörű javítás.
- Következő: a Billing fizetési szeletek (B6–B11), egyenként, külön PR-ban.
