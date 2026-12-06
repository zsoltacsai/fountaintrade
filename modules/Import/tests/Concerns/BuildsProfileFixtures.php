<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Concerns;

trait BuildsProfileFixtures
{
    /**
     * @return list<string>
     */
    protected function jutasoftHeader(): array
    {
        return ['Vonalkód', 'Megnevezés', 'Típus', 'Egys.ár', 'Készlet', 'Bizomány', 'Besz.ár', 'N/B Besz.ár', 'Átlag besz.ár', 'ÁFA%', 'Kód', 'Külsőkód', 'Utolsó eladás', 'Bevét.dátuma', 'Szállító', 'Súly', 'M.Egys', 'Tömeg', '', 'Akc', 'Listaár', 'Másodlagos vonalkódok', 'Speckod'];
    }

    /**
     * @return list<mixed>
     */
    protected function jutasoftRow(string $barcode, string $name, float|int $gross, float|int $stock, float|int $purchase, string $vat, string $code, float|int $consignment = 0, string $unit = 'DB', string $secondary = ''): array
    {
        return [$barcode, $name, 'Gyártó', $gross, $stock, $consignment, $purchase, $purchase * 1.27, $purchase, $vat, $code, '', '24.03.15', '.  .', 'Szállító', '1   db', $unit, '', null, '', $gross, $secondary, ''];
    }

    /**
     * @param  list<list<mixed>>  $rows
     * @return list<list<mixed>>
     */
    protected function jutasoftSheet(array $rows): array
    {
        $sheet = [
            ['Raktárkészlet nyomtatás'],
            ['A lista típusa :', 'Raktárkészlet'],
            ['Rendezés módja :', 'Vonalkód'],
            ['Árcsoport :', 'Eladási ár'],
            ['Szűrés :', 'Nincs'],
            ['Nyomtatás dátuma:', '24.03.15'],
            ['Nyomtatta :', 'Teszt'],
            ['Oldalszám :', '1'],
            [],
            $this->jutasoftHeader(),
            [],
            ...$rows,
        ];

        foreach (['5%', '18%', '27%', 'AJT', 'KAH-os'] as $index => $label) {
            $sheet[] = ['', 'Eladási érték '.$label.' ÁFA', '', '', 1000.0 * ($index + 1)];
        }

        return $sheet;
    }

    /**
     * @return list<string>
     */
    protected function axelHeader(): array
    {
        return ['Megnevezés', 'Cikkszám', 'Csoport', 'Készlet', 'Mértékegység', 'Nettó Beszerzési ár', 'Beszerzési ár pénznem', 'Nettó Eladási ár', 'Bruttó Eladási ár', 'Eladási ár pénznem', 'Vonalkód', 'Egyéb'];
    }

    /**
     * @return list<mixed>
     */
    protected function axelRow(string $name, string|float|null $sku, float|int $stock, float|int $purchase, float|int $net, float|int $gross, string|float|null $barcode, string $unit = 'db', string $currency = 'HUF'): array
    {
        return [$name, $sku, 'Csoport', $stock, $unit, $purchase, $currency, $net, $gross, $currency, $barcode, null];
    }

    /**
     * @param  list<list<mixed>>  $rows
     * @return array<string, list<list<mixed>>>
     */
    protected function axelWorkbook(array $rows): array
    {
        return ['Munka1' => [], 'Munka2' => [$this->axelHeader(), ...$rows]];
    }
}
