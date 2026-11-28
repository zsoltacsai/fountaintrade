<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Support\Str;
use Throwable;
use WeakMap;

final class ErrorReference
{
    /** @var WeakMap<Throwable, string> */
    private WeakMap $references;

    public function __construct()
    {
        $this->references = new WeakMap;
    }

    public function for(Throwable $exception): string
    {
        return $this->references[$exception] ??= Str::lower((string) Str::ulid());
    }
}
