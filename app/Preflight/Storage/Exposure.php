<?php

declare(strict_types=1);

namespace App\Preflight\Storage;

enum Exposure: string
{
    case Private = 'private';
    case Public = 'public';
    case Unknown = 'unknown';
    case NotApplicable = 'not-applicable';
}
