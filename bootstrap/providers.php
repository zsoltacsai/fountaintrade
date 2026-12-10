<?php

use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\ModuleServiceProvider;
use App\Providers\RateLimitServiceProvider;
use App\Providers\ResendMailServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    RateLimitServiceProvider::class,
    ResendMailServiceProvider::class,
    ModuleServiceProvider::class,
];
