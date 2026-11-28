<?php

declare(strict_types=1);

namespace LoadTest\Tests;

use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class RoutesOutsideLoadTestTest extends TestCase
{
    #[Test]
    public function the_load_test_endpoints_are_not_registered_outside_the_loadtest_environment(): void
    {
        $this->assertFalse(Route::has('loadtest.sales.store'));
        $this->getJson('/loadtest/tenants')->assertNotFound();
    }
}
