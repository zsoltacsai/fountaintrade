<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Branding;

use GdImage;

final readonly class LogoProcessor
{
    private const array ACCEPTED = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpeg'];

    /**
     * @throws BrandingRefused
     */
    public function process(string $bytes): ProcessedLogo
    {
        if ($bytes === '' || strlen($bytes) > (int) config('invoicing-own.branding.logo_max_upload_bytes')) {
            throw BrandingRefused::because('logo_too_large');
        }

        $info = @getimagesizefromstring($bytes);

        if ($info === false || ! isset(self::ACCEPTED[$info[2]])) {
            throw BrandingRefused::because('logo_type_not_allowed');
        }

        $limit = (int) config('invoicing-own.branding.logo_max_source_pixels');

        if ($info[0] < 1 || $info[1] < 1 || $info[0] > $limit || $info[1] > $limit) {
            throw BrandingRefused::because('logo_dimensions_not_allowed');
        }

        $source = @imagecreatefromstring($bytes);

        if (! $source instanceof GdImage) {
            throw BrandingRefused::because('logo_unreadable');
        }

        $scale = min(1.0, (int) config('invoicing-own.branding.logo_max_width') / $info[0], (int) config('invoicing-own.branding.logo_max_height') / $info[1]);
        $width = max(1, (int) round($info[0] * $scale));
        $height = max(1, (int) round($info[1] * $scale));

        $target = imagecreatetruecolor($width, $height);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagefill($target, 0, 0, (int) imagecolorallocatealpha($target, 255, 255, 255, 127));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $width, $height, $info[0], $info[1]);

        ob_start();
        imagepng($target, null, 9);
        $encoded = (string) ob_get_clean();

        if ($encoded === '' || strlen($encoded) > (int) config('invoicing-own.branding.logo_max_stored_bytes')) {
            throw BrandingRefused::because('logo_too_large');
        }

        return new ProcessedLogo($encoded, 'image/png', $width, $height, hash('sha256', $encoded));
    }
}
