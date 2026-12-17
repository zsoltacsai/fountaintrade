<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use FountainTrade\InvoicingOwn\Documentation\UserGuide;
use FountainTrade\InvoicingOwn\Tests\Concerns\PreparesOwnInvoicer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\TestCase;

final class OwnUserGuideTest extends TestCase
{
    use PreparesOwnInvoicer;
    use RefreshDatabase;

    public function test_the_documented_features_equal_the_registered_own_invoicer_routes(): void
    {
        $guide = $this->app->make(UserGuide::class);

        $this->assertSame([], array_values(array_diff($this->registeredRouteNames(), $guide->documentedRoutes())), 'A route is missing from the user guide.');
        $this->assertSame([], array_values(array_diff($guide->documentedRoutes(), $this->registeredRouteNames())), 'The user guide documents a route that does not exist.');
    }

    public function test_a_route_missing_from_the_guide_is_detected(): void
    {
        $documented = (new UserGuide)->documentedRoutes();
        $this->assertNotEmpty($documented);
        $incomplete = array_values(array_filter($documented, static fn (string $name): bool => $name !== 'invoicing.own.exports.download'));

        $this->assertNotSame([], array_diff($this->registeredRouteNames(), $incomplete));
    }

    public function test_the_guide_version_matches_the_configured_documentation_version(): void
    {
        $guide = new UserGuide;

        $this->assertSame((string) config('invoicing-own.documentation_version'), $guide->version());
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $guide->version());
        $this->assertStringContainsString($guide->version(), $guide->fileName());
    }

    public function test_the_guide_is_downloadable_as_a_versioned_attachment(): void
    {
        [, $owner] = $this->readyTenant();
        $guide = new UserGuide;

        $response = $this->actingAs($owner)->get(route('invoicing.own.guide.download'));

        $response->assertOk();
        $response->assertHeader('X-Guide-Version', $guide->version());
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString($guide->fileName(), (string) $response->headers->get('Content-Disposition'));
        $this->assertSame($guide->contents(), $response->getContent());
    }

    public function test_the_guide_needs_a_signed_in_user(): void
    {
        $this->readyTenant();

        $this->get(route('invoicing.own.guide.download'))->assertRedirect();
    }

    /**
     * @return list<string>
     */
    private function registeredRouteNames(): array
    {
        $names = [];

        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            $name = $route->getName();

            if (is_string($name) && str_starts_with($name, 'invoicing.own.')) {
                $names[] = $name;
            }
        }

        sort($names);

        return $names;
    }
}
