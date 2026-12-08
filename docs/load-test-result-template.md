# 500 bérlős terheléses teszt: eredmény-jegyzőkönyv

Másold ezt a fájlt `docs/load-test-result-YYYY-MM-DD.md` néven, és töltsd ki. A futás menete és a küszöbök: [`load-test.md`](load-test.md) 12. pont. A nyers fájlokat (`*.json`, `*.stats.csv`) ne commitold; a titkok, tokenek és kulcsok értéke nem kerül ide.

## 1. A futás adatai

| Mező | Érték |
|---|---|
| Dátum, kezdés és befejezés (UTC) | |
| Futtatta | |
| Tár, commit (`git rev-parse HEAD`) | |
| Szint (`loadtest/tiers/<név>.env`) és a `vps-tier.sh` kimenete | |
| Parancs (`loadtest/vps-500.sh …`) | |
| Teljes futási idő (a szkript utolsó sora) | |

## 2. A gép

| Mező | Érték |
|---|---|
| Szolgáltató és csomag | |
| vCPU, RAM, lemez (`nproc`, `free -m`, `df -h /var/lib/docker`) | |
| Operációs rendszer és kernel (`uname -a`) | |
| Docker és compose verzió | |
| cgroup (`stat -fc %T /sys/fs/cgroup`) | |
| Swap | |
| Más futó terhelés a mérés alatt (igen/nem, mi) | |

## 3. Az adat

| Mező | Érték |
|---|---|
| Generálás ideje (`generate wall time`) | |
| Bérlők, napok | 500, 365 |
| Táblasorok és méret (`loadtest:size`, `du -sh /var/lib/mysql`) | |

## 4. Ítélet (`verdict.txt`)

```
(másold ide a verdict.txt tartalmát)
```

| Forgatókönyv | Mérőszám | Mért érték | Küszöb | Ítélet |
|---|---|---|---|---|
| baseline | POS p95 / hiba | | 500 ms / 1% | |
| peak | POS p95 / hiba / elmaradt iteráció | | 500 ms / 1% / 0 | |
| feeds | feed p95 / hiba | | 30 s / 1% | |
| sync | szinkron p95 / hiba | | 5 s / 1% | |
| combined | POS, feed, szinkron p95 | | a fentiek | |
| fairness | kis bérlők p95 zaj alatt / előtte | | ≤ 1,5 | |
| stress | törési pont (átbocsátás, ahol a küszöb sérül) | | tájékoztató | |

## 5. Kiegészítő feltételek

| Mérőszám | Érték | Elfogadva (igen/nem) |
|---|---|---|
| OOM-leállítás, újraindítás (konténerenként) | | |
| A korlátok érvényesültek (`limits.txt`) | | |
| Holtpont (`Innodb_deadlocks` különbsége) | | |
| Zárolási várakozás (`Innodb_row_lock_waits` különbsége) | | |
| Buffer pool: lemezről olvasás aránya | | |
| `Max_used_connections` / `max_connections` | | |
| CPU átlag és maximum, memória maximum (`peak`) | | |

## 6. Megfigyelések

- Mi volt a szűk keresztmetszet (CPU, memória, adatbázis, php-fpm munkások)?
- Voltak-e kiugró késések, hibák, a napló szerint mi okozta?
- A futások közötti eltérés, ha több futás volt.

## 7. Döntés és következő lépések

| Kérdés | Válasz |
|---|---|
| A küszöbök megerősítve vagy módosítva (melyik, mire, miért) | |
| A worker-szám és a sor-beállítások (`QUEUE_WORKERS`, `QUEUE_FAIRNESS_*`) | |
| A hosting-csomag elegendő az első 500 bérlőre | |
| Szükséges hangolás vagy új mérés | |
| Átvétel (Tulajdonos neve, dátum) | |
