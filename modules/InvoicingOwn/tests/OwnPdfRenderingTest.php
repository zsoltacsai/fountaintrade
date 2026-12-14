<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\InvoicingOwn\Branding\BrandingManager;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Models\OwnDocumentFile;
use FountainTrade\InvoicingOwn\Models\OwnInvoicingSetting;
use FountainTrade\InvoicingOwn\Models\OwnLogo;
use FountainTrade\InvoicingOwn\Pdf\DompdfRenderer;
use FountainTrade\InvoicingOwn\Pdf\PdfRenderFailed;
use FountainTrade\InvoicingOwn\Pdf\PdfRenderRequest;
use FountainTrade\InvoicingOwn\Providers\OwnInvoiceProvider;
use FountainTrade\InvoicingOwn\Tests\Concerns\PreparesOwnInvoicer;
use FountainTrade\InvoicingOwn\Tests\Support\PdfText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use RuntimeException;
use Tests\TestCase;

final class OwnPdfRenderingTest extends TestCase
{
    use PreparesOwnInvoicer;
    use RefreshDatabase;

    public function test_html_and_script_in_a_line_name_appear_as_text(): void
    {
        [$tenantId] = $this->readyTenant();
        $name = '<script>alert(1)</script><b>bold</b> & <img src="http://127.0.0.1:9/x.png">';
        $lines = [new InvoiceLineData(1, $name, '1', 15, 2700, 15, 4, 19, 'db', 'HU_STANDARD', VatTreatment::Standard)];

        $this->issue($tenantId, 'render-1', $this->invoiceData(id: $this->insertInvoiceRow($tenantId, 'render-1'), tenantId: $tenantId, lines: $lines));

        $text = PdfText::extract($this->storedPdf());
        $this->assertStringContainsString('<script>alert(1)</script><b>bold</b>', $text);
        $this->assertStringContainsString('<img src="http://127.0.0.1:9/x.png">', $text);
    }

    public function test_the_engine_never_requests_remote_resources_or_reads_local_files(): void
    {
        $countFile = (string) tempnam(sys_get_temp_dir(), 'own-hits-');
        $port = $this->freePort();
        $server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:'.$port, __DIR__.'/Support/count_requests.php'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            array_merge(getenv(), ['OWN_COUNT_FILE' => $countFile]),
        );
        $this->assertIsResource($server);

        try {
            $this->waitFor($port);
            $base = 'http://127.0.0.1:'.$port;
            $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><link rel="stylesheet" href="'.$base.'/s.css">'
                .'<style>@import url('.$base.'/i.css); body{background:url('.$base.'/bg.png)}</style></head>'
                .'<body><img src="'.$base.'/logo.png" width="40"><img src="file:///etc/hostname" width="10"><p>Local only</p></body></html>';

            $bytes = (new DompdfRenderer)->render(new PdfRenderRequest($html, 'Remote', CarbonImmutable::now(), 'Oldal {PAGE} / {PAGES}'));

            $this->assertStringStartsWith('%PDF-', $bytes);
            $this->assertStringContainsString('Local only', PdfText::extract($bytes));
            $this->assertSame('', (string) file_get_contents($countFile));

            @file_get_contents($base.'/probe');
            $this->assertSame("hit\n", (string) file_get_contents($countFile));
        } finally {
            proc_terminate($server);
            proc_close($server);
            @unlink($countFile);
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_a_two_hundred_line_invoice_renders_within_the_measured_budget(): void
    {
        ini_set('memory_limit', '256M');
        [$tenantId] = $this->readyTenant();
        $lines = [];

        for ($index = 1; $index <= 200; $index++) {
            $lines[] = new InvoiceLineData($index, 'Árvíztűrő tükörfúrógép '.$index, '1', 1, 0, 1, 0, 1, 'db', 'HU_ZERO', VatTreatment::Standard);
        }

        memory_reset_peak_usage();
        $started = hrtime(true);
        $this->issue($tenantId, 'render-200', $this->invoiceData(id: $this->insertInvoiceRow($tenantId, 'render-200'), tenantId: $tenantId, lines: $lines, netTotal: 200, vatTotal: 0, grossTotal: 200));
        $seconds = (hrtime(true) - $started) / 1e9;

        $pdf = $this->storedPdf();
        $this->assertLessThan(15, $seconds);
        $this->assertGreaterThan(3, PdfText::pageCount($pdf));
        $this->assertStringContainsString('Árvíztűrő tükörfúrógép 200', PdfText::extract($pdf));
        $this->assertLessThan(256 * 1024 * 1024, memory_get_peak_usage(true));
    }

    public function test_the_preview_is_watermarked_has_no_number_and_is_not_stored(): void
    {
        [$tenantId, $owner] = $this->readyTenant();
        $invoiceId = $this->insertDraftInvoice($tenantId);

        $response = $this->actingAs($owner)->get(route('invoicing.own.preview', $invoiceId));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $text = PdfText::extract((string) $response->getContent());
        $this->assertStringContainsString('PISZKOZAT – nem számla', $text);
        $this->assertStringContainsString('Draft line 1', $text);
        $this->assertDoesNotMatchRegularExpression('/FT-\d{4}-\d{6}/', $text);
        $this->assertStringNotContainsString('Sorszám', $text);
        $this->assertSame(0, OwnDocumentFile::query()->count());
        $this->assertSame(0, OwnDocument::query()->count());
        $this->assertSame([], Storage::disk('s3')->allFiles());
        $this->assertNull(DB::table('invoicing_invoices')->where('id', $invoiceId)->value('pdf_path'));
    }

    public function test_the_preview_refuses_issued_invoices_unknown_invoices_and_unauthorised_users(): void
    {
        [$tenantId, $owner] = $this->readyTenant();
        $issued = $this->insertInvoiceRow($tenantId, 'render-issued');

        $this->actingAs($owner)->getJson(route('invoicing.own.preview', $issued))->assertUnprocessable()->assertJsonValidationErrors('invoice');
        $this->actingAs($owner)->get(route('invoicing.own.preview', 999999))->assertNotFound();
        $this->get(route('invoicing.own.preview', $issued))->assertRedirect();
    }

    public function test_the_preview_is_rate_limited(): void
    {
        [, $owner] = $this->readyTenant();

        foreach (range(1, 20) as $attempt) {
            $this->actingAs($owner)->get(route('invoicing.own.preview', 999999))->assertNotFound();
        }

        $this->actingAs($owner)->get(route('invoicing.own.preview', 999999))->assertStatus(429);
    }

    public function test_the_logo_is_type_and_size_checked_and_reencoded(): void
    {
        [, $owner] = $this->readyTenant();
        $url = route('invoicing.own.branding.logo.store');

        $this->actingAs($owner)->postJson($url, ['logo' => UploadedFile::fake()->createWithContent('logo.gif', $this->image('gif', 50, 50))])->assertUnprocessable()->assertJsonValidationErrors('logo');
        $this->actingAs($owner)->postJson($url, ['logo' => UploadedFile::fake()->createWithContent('logo.png', 'not an image')])->assertUnprocessable()->assertJsonValidationErrors('logo');
        $this->actingAs($owner)->postJson($url, ['logo' => UploadedFile::fake()->createWithContent('logo.png', $this->image('png', 4001, 10))])->assertUnprocessable()->assertJsonValidationErrors('logo');
        $this->actingAs($owner)->postJson($url, ['logo' => UploadedFile::fake()->createWithContent('logo.png', str_repeat('a', 1_048_577))])->assertUnprocessable()->assertJsonValidationErrors('logo');
        $this->assertSame(0, OwnLogo::query()->count());

        $source = $this->image('png', 800, 400);
        $this->actingAs($owner)->postJson($url, ['logo' => UploadedFile::fake()->createWithContent('logo.png', $source)])->assertOk()->assertJsonPath('branding.has_logo', true);

        $logo = OwnLogo::query()->sole();
        $this->assertSame('image/png', $logo->mime);
        $this->assertSame([400, 200], [$logo->width, $logo->height]);
        $this->assertNotSame($source, $logo->contents);
        $this->assertSame(hash('sha256', $logo->contents), $logo->sha256);
        $this->actingAs($owner)->get(route('invoicing.own.branding.logo.show'))->assertOk()->assertHeader('Content-Type', 'image/png');

        $this->actingAs($owner)->postJson($url, ['logo' => UploadedFile::fake()->createWithContent('logo.jpg', $this->image('jpeg', 600, 200))])->assertOk();
        $this->assertSame(2, OwnLogo::query()->count());
        $this->actingAs($owner)->deleteJson(route('invoicing.own.branding.logo.destroy'))->assertOk()->assertJsonPath('branding.has_logo', false);
    }

    public function test_a_failing_settings_save_leaves_no_logo_row_behind(): void
    {
        [, $owner] = $this->readyTenant();
        $event = 'eloquent.saving: '.OwnInvoicingSetting::class;
        Event::listen($event, static function (): never {
            throw new RuntimeException('forced settings failure');
        });

        try {
            $this->app->make(BrandingManager::class)->storeLogo($owner->id, $this->image('png', 50, 50));
            $this->fail('The failing settings save must surface.');
        } catch (RuntimeException) {
            Event::forget($event);
        }

        $this->assertSame(0, OwnLogo::query()->count());
        $this->assertNull(OwnInvoicingSetting::query()->first()?->logo_sha256);
    }

    public function test_an_unwritable_work_directory_fails_with_a_clear_code(): void
    {
        config(['invoicing-own.pdf.work_directory' => '/proc/own-pdf-work']);

        try {
            (new DompdfRenderer)->render(new PdfRenderRequest('<p>x</p>', 't', CarbonImmutable::now(), '{PAGE}'));
            $this->fail('An unusable work directory must fail.');
        } catch (PdfRenderFailed $failure) {
            $this->assertSame('directory_not_creatable', $failure->getMessage());
        }

        config(['invoicing-own.pdf.work_directory' => '']);
        $this->expectExceptionMessage('directory_not_configured');
        (new DompdfRenderer)->render(new PdfRenderRequest('<p>x</p>', 't', CarbonImmutable::now(), '{PAGE}'));
    }

    public function test_the_footer_text_has_a_documented_upper_bound(): void
    {
        [, $owner] = $this->readyTenant();
        $url = route('invoicing.own.branding.update');

        $this->actingAs($owner)->putJson($url, ['footer_text' => str_repeat('á', 500), 'default_appearance' => 'paper'])->assertOk()->assertJsonPath('branding.default_appearance', 'paper');
        $this->actingAs($owner)->putJson($url, ['footer_text' => str_repeat('á', 501), 'default_appearance' => 'paper'])->assertUnprocessable()->assertJsonValidationErrors('footer_text');
        $this->actingAs($owner)->putJson($url, ['footer_text' => 'x', 'default_appearance' => 'telepathy'])->assertUnprocessable()->assertJsonValidationErrors('default_appearance');
    }

    public function test_only_a_tenant_manager_may_change_the_branding(): void
    {
        $this->readyTenant();
        [$otherTenant, $member] = $this->tenantWithMember(SystemRole::Cashier);
        $this->actAsTenant($otherTenant);

        $this->actingAs($member)->putJson(route('invoicing.own.branding.update'), ['footer_text' => 'x', 'default_appearance' => 'paper'])->assertForbidden();
        $this->actingAs($member)->postJson(route('invoicing.own.branding.logo.store'), ['logo' => UploadedFile::fake()->createWithContent('logo.png', $this->image('png', 10, 10))])->assertForbidden();
    }

    public function test_the_issued_pdf_embeds_the_logo_and_the_payload_records_its_digest(): void
    {
        [$tenantId, $owner] = $this->readyTenant();
        $this->actingAs($owner)->postJson(route('invoicing.own.branding.logo.store'), ['logo' => UploadedFile::fake()->createWithContent('logo.png', $this->image('png', 300, 100))])->assertOk();

        $this->issue($tenantId, 'render-logo');

        $payload = json_decode(OwnDocument::query()->sole()->payload, true);
        $this->assertSame(OwnLogo::query()->sole()->sha256, $payload['branding']['logo_sha256']);
        $this->assertStringContainsString('/Subtype /Image', $this->storedPdf());
    }

    private function storedPdf(): string
    {
        $document = OwnDocument::query()->latest('id')->firstOrFail();
        $bytes = $this->provider()->fetchPdf((string) $document->id, new InvoiceProviderCredentials('own', []));
        $this->assertNotNull($bytes);

        return $bytes;
    }

    private function provider(): OwnInvoiceProvider
    {
        $this->app->forgetInstance(OwnInvoiceProvider::class);

        return $this->app->make(OwnInvoiceProvider::class);
    }

    private function issue(int $tenantId, string $key, ?InvoiceData $invoice = null): void
    {
        $invoice ??= $this->invoiceData(id: $this->insertInvoiceRow($tenantId, $key), tenantId: $tenantId);
        $this->provider()->issue($invoice, new InvoiceProviderCredentials('own', []), $key);
    }

    private function image(string $type, int $width, int $height): string
    {
        $image = imagecreatetruecolor(max(1, $width), max(1, $height));
        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, 0x3366CC);

        ob_start();
        match ($type) {
            'gif' => imagegif($image),
            'jpeg' => imagejpeg($image),
            default => imagepng($image),
        };

        return (string) ob_get_clean();
    }

    private function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $this->assertNotFalse($socket);
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        return $port;
    }

    private function waitFor(int $port): void
    {
        for ($attempt = 0; $attempt < 50; $attempt++) {
            $connection = @fsockopen('127.0.0.1', $port, $errorCode, $errorMessage, 0.2);

            if ($connection !== false) {
                fclose($connection);

                return;
            }

            usleep(100_000);
        }

        $this->fail('The request counting server did not start.');
    }
}
