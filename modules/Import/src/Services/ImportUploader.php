<?php

declare(strict_types=1);

namespace FountainTrade\Import\Services;

use App\Models\User;
use FountainTrade\Core\Contracts\Import\ImportTarget;
use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Profiles\ImportProfile;
use FountainTrade\Import\Profiles\ProfileRepository;
use FountainTrade\Import\Reading\CsvFile;
use FountainTrade\Import\Reading\FileSniffer;
use FountainTrade\Import\Reading\SpreadsheetFile;
use FountainTrade\Import\Support\ImportRunException;
use FountainTrade\Import\Support\ImportStatus;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

final readonly class ImportUploader
{
    public function __construct(
        private FilesystemManager $storage,
        private ImportAudit $audit,
        private ProfileRepository $profiles,
    ) {}

    public function store(UploadedFile $file, ImportTarget $target, User $user, int $tenantId, ?string $profileKey = null): ImportRun
    {
        $path = $file->getRealPath();
        $size = (int) $file->getSize();
        $extension = strtolower($file->getClientOriginalExtension());

        if ($path === false || $size > (int) config('import.max_file_bytes')) {
            throw new ImportRunException('file_too_large');
        }

        if ($size === 0) {
            throw new ImportRunException('file_empty');
        }

        $format = $this->assertFormat($path, $extension);

        $sheet = null;
        $sheets = null;

        if ($format === 'csv') {
            [$encoding, $delimiter] = $this->detect($path);
        } else {
            [$encoding, $delimiter] = [null, null];
            [$sheet, $sheets] = $this->inspect($path, $format);
        }

        $profile = $this->profile($profileKey, $target, $format);
        $options = [...$this->defaultOptions($target), ...($profile === null ? [] : [...$profile->defaultOptions(), ...$profile->targets[$target->key()]->options])];

        $run = DB::transaction(function () use ($file, $path, $size, $user, $target, $format, $encoding, $delimiter, $sheet, $sheets, $options, $profile): ImportRun {
            $run = ImportRun::query()->create([
                'target' => $target->key(),
                'status' => ImportStatus::Uploaded,
                'created_by' => $user->id,
                'locale' => app()->getLocale(),
                'original_name' => $this->displayName($file->getClientOriginalName()),
                'source_size' => $size,
                'source_sha256' => (string) hash_file('sha256', $path),
                'format' => $format,
                'encoding' => $encoding,
                'delimiter' => $delimiter,
                'sheet' => $sheet,
                'sheets' => $sheets,
                'profile' => $profile?->key,
                'profile_version' => $profile?->version,
                'header_row' => 1,
                'options' => $options,
                'file_expires_at' => now()->addHours((int) config('import.upload_retention_hours', 24)),
            ]);

            $stored = $this->storage->disk($this->disk())->putFileAs(
                'tenants/'.$run->tenant_id.'/imports/'.$run->id,
                $file,
                'source.'.$format,
            );

            if (! is_string($stored)) {
                throw new ImportRunException('storage_unavailable', 503);
            }

            $run->source_path = $stored;
            $run->save();

            return $run;
        });

        $this->audit->record('import.run.created', $run, $user->id, [
            'format' => $run->format,
            'size' => $run->source_size,
            'sha256' => $run->source_sha256,
        ]);

        return $run;
    }

    private function profile(?string $key, ImportTarget $target, string $format): ?ImportProfile
    {
        if ($key === null || $key === '') {
            return null;
        }

        $profile = $this->profiles->find($key);

        if ($profile === null || ! $profile->supports($target->key(), $format) || ! $profile->declaredBy($target)) {
            throw new ImportRunException('profile_unavailable');
        }

        return $profile;
    }

    public function disk(): string
    {
        return (string) config('import.disk', 's3');
    }

    /**
     * @return array<string, string>
     */
    public function defaultOptions(ImportTarget $target): array
    {
        $options = ['on_existing' => 'update', 'empty_value' => 'ignore', 'error_policy' => 'skip_invalid'];

        foreach ($target->options() as $option) {
            $options[$option->key] = $option->default;
        }

        return $options;
    }

    private function assertFormat(string $path, string $extension): string
    {
        $kind = FileSniffer::sniff($path);

        if ($kind === FileSniffer::EMPTY) {
            throw new ImportRunException('file_empty');
        }

        if ($extension === 'xlsm') {
            throw new ImportRunException('macro_enabled');
        }

        if (! in_array($extension, ['csv', 'xlsx', 'xls'], true)) {
            throw new ImportRunException('unsupported_format');
        }

        if ($extension === 'csv') {
            if ($kind !== FileSniffer::TEXT) {
                throw new ImportRunException('format_mismatch');
            }

            return 'csv';
        }

        if (! in_array($kind, [FileSniffer::ZIP, FileSniffer::OLE], true)) {
            throw new ImportRunException('format_mismatch');
        }

        $workbook = FileSniffer::workbook($path);

        if ($workbook === FileSniffer::WORKBOOK_ENCRYPTED) {
            throw new ImportRunException('encrypted_file');
        }

        if ($workbook === FileSniffer::WORKBOOK_MACRO) {
            throw new ImportRunException('macro_enabled');
        }

        if ($workbook !== $extension) {
            throw new ImportRunException('format_mismatch');
        }

        return $extension;
    }

    /**
     * @return array{0: string, 1: list<array{name: string, rows: int, columns: int}>}
     */
    private function inspect(string $path, string $format): array
    {
        $file = SpreadsheetFile::ofPath($path, $format);

        $file->guard();
        $sheet = $file->defaultSheet();
        $file->select($sheet)->assertWithinLimits();

        return [(string) $sheet, $file->selectableSheets()];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function detect(string $path): array
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new ImportRunException('storage_unavailable', 503);
        }

        $csv = CsvFile::copyOf($handle);
        fclose($handle);

        try {
            $encoding = $csv->detectEncoding();
            $delimiter = $csv->detectDelimiter($encoding);

            foreach ($csv->rows($encoding, $delimiter) as $cells) {
                if (count($cells) > (int) config('import.max_columns')) {
                    throw new ImportRunException('too_many_columns');
                }

                break;
            }
        } finally {
            $csv->close();
        }

        return [$encoding, $delimiter];
    }

    private function displayName(string $name): string
    {
        $base = basename(str_replace('\\', '/', $name));
        $clean = preg_replace('/[\p{C}\/\\\\]+/u', '', $base);

        return mb_substr(is_string($clean) && $clean !== '' ? $clean : 'import.csv', 0, 120);
    }
}
