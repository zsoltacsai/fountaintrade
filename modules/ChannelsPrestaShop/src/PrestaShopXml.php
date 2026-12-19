<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsPrestaShop;

use Illuminate\Support\Str;
use SimpleXMLElement;

final class PrestaShopXml
{
    private const array READ_ONLY = ['manufacturer_name', 'quantity', 'position_in_category', 'date_add', 'date_upd'];

    public static function parse(string $raw): ?SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($raw, options: LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $xml === false ? null : $xml;
    }

    public static function resource(SimpleXMLElement $document, string $name): ?SimpleXMLElement
    {
        return isset($document->{$name}) ? $document->{$name} : null;
    }

    public static function set(SimpleXMLElement $resource, string $field, string $value): void
    {
        if (! isset($resource->{$field})) {
            $resource->addChild($field);
        }

        $resource->{$field} = $value;
    }

    public static function setLocalized(SimpleXMLElement $resource, string $field, string $value, string $languageId): void
    {
        if (! isset($resource->{$field})) {
            $resource->addChild($field);
        }

        $node = $resource->{$field};
        $languages = $node->language;

        if (count($languages) === 0) {
            $child = $node->addChild('language');
            $child->addAttribute('id', $languageId);
            $child[0] = $value;

            return;
        }

        foreach ($languages as $language) {
            $language[0] = $value;
        }
    }

    public static function stripReadOnly(SimpleXMLElement $resource): void
    {
        foreach (self::READ_ONLY as $field) {
            if (isset($resource->{$field})) {
                unset($resource->{$field});
            }
        }
    }

    public static function slug(string $text): string
    {
        $slug = substr(Str::slug($text), 0, 100);

        return $slug === '' ? 'product' : $slug;
    }

    public static function render(SimpleXMLElement $document): string
    {
        return (string) $document->asXML();
    }
}
