<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Import;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Import\Tests\Concerns\InteractsWithImports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ImportEncodingFlowTest extends TestCase
{
    use InteractsWithImports;
    use RefreshDatabase;

    private int $tenantId;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareImports();
        [$this->tenantId, $this->user] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($this->tenantId);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function files(): iterable
    {
        yield 'windows-1250 with typographic quotes' => ['Windows-1250', 'Windows-1250'];
        yield 'iso-8859-2 with letters only iso has' => ['ISO-8859-2', 'ISO-8859-2'];
        yield 'utf-8' => ['UTF-8', 'UTF-8'];
    }

    #[DataProvider('files')]
    public function test_a_hungarian_customer_file_is_detected_and_imported_with_every_accent(string $encoding, string $expected): void
    {
        $names = match ($encoding) {
            'Windows-1250' => ['Árvíztűrő „Tükörfúró” Kft.', 'Őszi Körte Bt.'],
            'ISO-8859-2' => ['Árvíztűrő Tükörfúró Kft.', 'Śląska Őszi Bt.'],
            default => ['Árvíztűrő „Tükörfúró” Kft.', 'Őszi Körte Bt.'],
        };
        $text = implode("\r\n", ['Név;E-mail;Adószám;Város', $names[0].';a@example.com;;Győr', $names[1].';b@example.com;;Szőny'])."\r\n";
        $bytes = $encoding === 'UTF-8' ? $text : (string) iconv('UTF-8', $encoding, $text);

        $run = $this->uploadedRun($this->user, $bytes);
        $show = $this->actingAs($this->user)->getJson(route('import.runs.show', ['run' => $run->id]))->assertOk();

        $this->assertSame($expected, $show->json('preview.encoding'));
        $this->assertSame(['Név', 'E-mail', 'Adószám', 'Város'], $show->json('preview.headers'));

        $this->saveMapping($this->user, $run, $show->json('suggested_mapping'))->assertOk();
        $this->actingAs($this->user)->postJson(route('import.runs.validate', ['run' => $run->id]))->assertOk();
        $this->actingAs($this->user)->postJson(route('import.runs.start', ['run' => $run->id]))->assertOk();

        $this->assertSame($names, DB::table('customers_customers')->where('tenant_id', $this->tenantId)->orderBy('id')->pluck('name')->all());
        $this->assertSame(['Győr', 'Szőny'], DB::table('customers_customers')->where('tenant_id', $this->tenantId)->orderBy('id')->pluck('city')->all());
    }
}
