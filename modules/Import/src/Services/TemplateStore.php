<?php

declare(strict_types=1);

namespace FountainTrade\Import\Services;

use App\Models\User;
use FountainTrade\Core\Contracts\Import\ImportTarget;
use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Models\ImportTemplate;
use FountainTrade\Import\Parsing\HeaderNormalizer;
use FountainTrade\Import\Support\ImportRunException;
use Illuminate\Database\UniqueConstraintViolationException;

final readonly class TemplateStore
{
    private const array DELIMITER_TOKENS = [';' => 'semicolon', ',' => 'comma', "\t" => 'tab'];

    /**
     * @return list<ImportTemplate>
     */
    public function forTarget(string $target): array
    {
        return array_values(ImportTemplate::query()->where('target', $target)->orderBy('name')->get()->all());
    }

    /**
     * @param  list<string>  $headers
     */
    public function save(ImportRun $run, string $name, array $headers, User $user): ImportTemplate
    {
        $mapping = $run->mapping;

        if ($mapping === null) {
            throw new ImportRunException('run_not_ready', 409);
        }

        $names = [];

        foreach ($mapping as $field => $index) {
            $header = trim($headers[$index] ?? '');

            if ($header !== '') {
                $names[$field] = mb_substr($header, 0, 255);
            }
        }

        if ($names === []) {
            throw new ImportRunException('template_empty');
        }

        $display = mb_substr(trim($name), 0, 80);
        $key = mb_strtolower($display);

        if ($key === '') {
            throw new ImportRunException('template_name_required');
        }

        $existing = ImportTemplate::query()->where('target', $run->target)->where('name_key', $key)->first();

        if ($existing === null && ImportTemplate::query()->where('target', $run->target)->count() >= (int) config('import.max_templates', 50)) {
            throw new ImportRunException('template_limit');
        }

        $attributes = [
            'name' => $display,
            'format' => $run->format,
            'format_options' => [
                'encoding' => $run->encoding,
                'delimiter' => $run->delimiter === null ? null : (self::DELIMITER_TOKENS[$run->delimiter] ?? null),
                'header_row' => $run->header_row,
                'sheet' => $run->sheet,
            ],
            'mapping' => $names,
            'options' => $run->options ?? [],
        ];

        if ($existing !== null) {
            $existing->forceFill($attributes)->save();

            return $existing;
        }

        try {
            return ImportTemplate::query()->create([...$attributes, 'target' => $run->target, 'name_key' => $key, 'created_by' => $user->id]);
        } catch (UniqueConstraintViolationException) {
            $concurrent = ImportTemplate::query()->where('target', $run->target)->where('name_key', $key)->first();

            if ($concurrent === null) {
                throw new ImportRunException('template_conflict', 409);
            }

            $concurrent->forceFill($attributes)->save();

            return $concurrent;
        }
    }

    /**
     * @param  list<string>  $headers
     * @return array<string, int>
     */
    public function resolveMapping(ImportTemplate $template, array $headers): array
    {
        $normalized = array_map(HeaderNormalizer::normalize(...), $headers);
        $mapping = [];
        $used = [];

        foreach ($template->mapping as $field => $header) {
            $wanted = HeaderNormalizer::normalize($header);

            if ($wanted === '') {
                continue;
            }

            foreach ($normalized as $index => $candidate) {
                if (! isset($used[$index]) && $candidate === $wanted) {
                    $mapping[$field] = $index;
                    $used[$index] = true;

                    break;
                }
            }
        }

        return $mapping;
    }

    /**
     * @return array<string, string>
     */
    public function applicableOptions(ImportTemplate $template, ImportTarget $target): array
    {
        $allowed = [
            'on_existing' => ['update', 'skip'],
            'empty_value' => ['ignore', 'clear'],
            'error_policy' => ['skip_invalid', 'require_clean'],
        ];

        foreach ($target->options() as $option) {
            $allowed[$option->key] = $option->values;
        }

        $options = [];

        foreach ($template->options as $key => $value) {
            if (isset($allowed[$key]) && is_string($value) && in_array($value, $allowed[$key], true)) {
                $options[$key] = $value;
            }
        }

        return $options;
    }
}
