<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests\Concerns;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\InvoicingOwn\Exports\OwnExportBuilder;
use FountainTrade\InvoicingOwn\Exports\OwnExports;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Models\OwnExport;
use FountainTrade\InvoicingOwn\Pdf\OwnDocumentPdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

trait ReadsOwnExports
{
    use ReportsToTaxAuthority;

    /**
     * @param  list<string>  $dates
     * @return list<string>
     */
    protected function issueDatedInvoices(int $tenantId, string $prefix, array $dates): array
    {
        $numbers = [];

        foreach ($dates as $index => $date) {
            $this->travelTo(CarbonImmutable::parse($date.' 12:00:00', 'Europe/Budapest'));
            $this->issueInvoice($tenantId, $prefix.'-'.$index);
            $this->travelBack();
            $document = OwnDocument::query()->orderByDesc('id')->firstOrFail();
            $this->app->make(OwnDocumentPdf::class)->attempt($document);
            $numbers[] = $document->document_number;
        }

        return $numbers;
    }

    protected function exports(): OwnExports
    {
        $this->app->forgetInstance(OwnExports::class);

        return $this->app->make(OwnExports::class);
    }

    protected function buildExport(OwnExport $export): OwnExport
    {
        $this->app->make(OwnExportBuilder::class)->run($export->id);

        return OwnExport::query()->whereKey($export->id)->firstOrFail();
    }

    /**
     * @return array<string, string>
     */
    protected function zipEntries(OwnExport $export): array
    {
        $path = tempnam(sys_get_temp_dir(), 'own-export-');
        $this->assertNotFalse($path);
        file_put_contents($path, (string) Storage::disk('s3')->get((string) $export->file_path));
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $entries = [];

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = (string) $zip->getNameIndex($index);
            $entries[$name] = (string) $zip->getFromIndex($index);
        }

        $zip->close();
        unlink($path);

        return $entries;
    }

    /**
     * @return list<list<string|null>>
     */
    protected function manifestRows(string $manifest): array
    {
        $rows = [];

        foreach (preg_split('/\R/', trim($manifest)) ?: [] as $line) {
            $rows[] = str_getcsv($line, ',', '"', '');
        }

        return $rows;
    }

    protected function memberOfTenant(int $tenantId, SystemRole $role): User
    {
        [, $member] = $this->tenantWithMember($role);
        DB::table('core_tenant_user')->where('user_id', $member->id)->update(['tenant_id' => $tenantId]);
        DB::table('core_model_has_roles')->where('model_id', $member->id)->update(['tenant_id' => $tenantId]);

        return $member;
    }
}
