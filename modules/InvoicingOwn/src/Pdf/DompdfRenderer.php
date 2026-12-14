<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Pdf;

use Composer\InstalledVersions;
use Dompdf\Dompdf;
use Dompdf\Options;
use Throwable;

final readonly class DompdfRenderer implements PdfRenderer
{
    public const string NAME = 'dompdf';

    public const string FONT = 'DejaVu Sans';

    public const string MINIMUM_MEMORY = '256M';

    public function name(): string
    {
        return self::NAME;
    }

    public function version(): string
    {
        return ltrim((string) InstalledVersions::getPrettyVersion('dompdf/dompdf'), 'v');
    }

    public function render(PdfRenderRequest $request): string
    {
        $this->ensureMemory();
        $options = $this->options();

        try {
            $dompdf = new Dompdf($options);
            $dompdf->setPaper('A4');
            $dompdf->loadHtml($request->html, 'UTF-8');
            $dompdf->addInfo('Title', $request->title);
            $dompdf->addInfo('CreationDate', 'D:'.$request->createdAt->utc()->format('YmdHis').'Z');
            $dompdf->render();

            $canvas = $dompdf->getCanvas();
            $font = $dompdf->getFontMetrics()->getFont(self::FONT, 'normal');
            $label = str_replace(['{PAGE}', '{PAGES}'], ['{PAGE_NUM}', '{PAGE_COUNT}'], $request->pageLabel);
            $canvas->page_text($canvas->get_width() - 140, $canvas->get_height() - 28, $label, $font, 8);

            $output = $dompdf->output();
        } catch (Throwable $failure) {
            throw PdfRenderFailed::because('dompdf_failed', $failure);
        } finally {
            unset($canvas, $dompdf);
            gc_collect_cycles();
        }

        if (! str_starts_with($output, '%PDF-')) {
            throw PdfRenderFailed::because('dompdf_empty_output');
        }

        return $output;
    }

    private function options(): Options
    {
        $work = $this->directory((string) config('invoicing-own.pdf.work_directory'));
        $chroot = $this->directory((string) config('invoicing-own.pdf.chroot'));

        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('isJavascriptEnabled', false);
        $options->set('isFontSubsettingEnabled', true);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('chroot', $chroot);
        $options->set('defaultFont', self::FONT);
        $options->set('tempDir', $work);
        $options->set('fontCache', $work);
        $options->set('logOutputFile', '');

        return $options;
    }

    private function directory(string $path): string
    {
        if ($path === '') {
            throw PdfRenderFailed::because('directory_not_configured');
        }

        if (! is_dir($path) && ! @mkdir($path, 0700, true) && ! is_dir($path)) {
            throw PdfRenderFailed::because('directory_not_creatable');
        }

        if (! is_writable($path)) {
            throw PdfRenderFailed::because('directory_not_writable');
        }

        return $path;
    }

    private function ensureMemory(): void
    {
        $limit = (string) ini_get('memory_limit');

        if ($limit === '' || $limit === '-1') {
            return;
        }

        if ($this->bytes($limit) < $this->bytes(self::MINIMUM_MEMORY)) {
            ini_set('memory_limit', self::MINIMUM_MEMORY);
        }
    }

    private function bytes(string $value): int
    {
        $number = (int) $value;

        return match (strtoupper(substr(trim($value), -1))) {
            'G' => $number * 1024 ** 3,
            'M' => $number * 1024 ** 2,
            'K' => $number * 1024,
            default => $number,
        };
    }
}
