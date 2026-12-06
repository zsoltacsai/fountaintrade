<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class SourceHygieneTest extends TestCase
{
    public function test_the_import_source_never_touches_another_modules_tables_or_models(): void
    {
        $offences = [];

        foreach ($this->sourceFiles() as $path => $contents) {
            if (preg_match('/\b(?:customers|catalog|inventory|pos|cash|invoicing|purchasing|reports|loyalty|core)_[a-z_]+\b/', $contents, $match) === 1) {
                $offences[] = $path.': '.$match[0];
            }

            if (preg_match('/use FountainTrade\\\\(?!Import\\\\|Core\\\\Contracts\\\\)[A-Za-z]+\\\\/', $contents, $match) === 1) {
                $offences[] = $path.': '.$match[0];
            }
        }

        $this->assertSame([], $offences);
    }

    /**
     * @return array<string, string>
     */
    private function sourceFiles(): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/src', RecursiveDirectoryIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[$file->getPathname()] = (string) file_get_contents($file->getPathname());
            }
        }

        return $files;
    }
}
