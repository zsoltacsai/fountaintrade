<?php

declare(strict_types=1);

namespace Tests\Feature\Container;

use Closure;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Container\Container;
use ReflectionClass;
use ReflectionFunction;
use ReflectionNamedType;
use Tests\TestCase;

final class ScopedBindingCaptureTest extends TestCase
{
    public function test_no_shared_binding_keeps_a_reference_to_a_scoped_service(): void
    {
        $this->assertSame([], $this->violations());
    }

    public function test_a_shared_binding_that_takes_a_scoped_service_is_detected(): void
    {
        $this->app->singleton(SingletonHoldingTenantContext::class);

        $violations = $this->violations();

        $this->assertArrayHasKey(SingletonHoldingTenantContext::class, $violations);
        $this->assertSame(TenantContext::class, $violations[SingletonHoldingTenantContext::class]);
    }

    /**
     * @return array<string, string>
     */
    private function violations(): array
    {
        $scoped = $this->scopedAbstracts();
        $violations = [];

        foreach ($this->app->getBindings() as $abstract => $binding) {
            if (! $binding['shared'] || in_array($abstract, $scoped, true)) {
                continue;
            }

            $captured = $this->capturedScoped($this->concreteOf($binding['concrete']), $scoped, []);

            if ($captured !== null) {
                $violations[$abstract] = $captured;
            }
        }

        return $violations;
    }

    /**
     * @return list<string>
     */
    private function scopedAbstracts(): array
    {
        $property = (new ReflectionClass(Container::class))->getProperty('scopedInstances');

        $scoped = array_map(
            fn (string $abstract): string => $this->app->getAlias($abstract),
            array_values((array) $property->getValue($this->app)),
        );

        return [...$scoped, TenantContext::class, ManagesTenantContext::class];
    }

    private function concreteOf(mixed $concrete): ?string
    {
        if (is_string($concrete)) {
            return $concrete;
        }

        if (! $concrete instanceof Closure) {
            return null;
        }

        $variables = (new ReflectionFunction($concrete))->getStaticVariables();

        return isset($variables['abstract'], $variables['concrete']) && is_string($variables['concrete'])
            ? $variables['concrete']
            : null;
    }

    /**
     * @param  list<string>  $scoped
     * @param  list<string>  $visited
     */
    private function capturedScoped(?string $class, array $scoped, array $visited): ?string
    {
        if ($class === null || in_array($class, $visited, true) || ! class_exists($class)) {
            return null;
        }

        $constructor = (new ReflectionClass($class))->getConstructor();

        if ($constructor === null) {
            return null;
        }

        $visited[] = $class;

        foreach ($constructor->getParameters() as $parameter) {
            $type = $parameter->getType();

            if (! $type instanceof ReflectionNamedType || $type->isBuiltin()) {
                continue;
            }

            $dependency = $this->app->getAlias($type->getName());

            if (in_array($dependency, $scoped, true)) {
                return $dependency;
            }

            $binding = $this->app->getBindings()[$dependency] ?? null;
            $next = $binding !== null ? $this->concreteOf($binding['concrete']) : $dependency;
            $captured = $this->capturedScoped($next, $scoped, $visited);

            if ($captured !== null) {
                return $captured;
            }
        }

        return null;
    }
}

final readonly class SingletonHoldingTenantContext
{
    public function __construct(public TenantContext $context) {}
}
