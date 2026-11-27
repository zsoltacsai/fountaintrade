<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPat\Selector\Selector;
use PHPat\Test\Attributes\TestRule;
use PHPat\Test\Builder\Rule;
use PHPat\Test\PHPat;

final class ModuleBoundaries
{
    public const string MODULE_NAMESPACE = 'FountainTrade';

    public const string PUBLIC_SURFACE = '/^FountainTrade\\\\[A-Za-z0-9]+\\\\(Contracts|Events)(\\\\|$)/';

    /**
     * @return iterable<string, Rule>
     */
    #[TestRule]
    public function modules_use_only_their_own_code_and_public_surfaces_of_other_modules(): iterable
    {
        foreach (self::moduleNamespaces() as $module => $namespace) {
            yield $module => PHPat::rule()
                ->classes(Selector::inNamespace($namespace))
                ->shouldNot()
                ->dependOn()
                ->classes(Selector::inNamespace(self::MODULE_NAMESPACE))
                ->excluding(
                    Selector::inNamespace($namespace),
                    Selector::inNamespace(self::PUBLIC_SURFACE, true),
                )
                ->because(sprintf('the %s module may only use the Contracts and Events of other modules', $module));
        }
    }

    #[TestRule]
    public function application_uses_only_public_surfaces_of_modules(): Rule
    {
        return PHPat::rule()
            ->classes(
                Selector::inNamespace('App'),
                Selector::inNamespace('Database'),
            )
            ->shouldNot()
            ->dependOn()
            ->classes(Selector::inNamespace(self::MODULE_NAMESPACE))
            ->excluding(Selector::inNamespace(self::PUBLIC_SURFACE, true))
            ->because('the application may only use the Contracts and Events of modules');
    }

    #[TestRule]
    public function modules_do_not_use_the_application_http_layer(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace(self::MODULE_NAMESPACE))
            ->shouldNot()
            ->dependOn()
            ->classes(Selector::inNamespace('App\Http'))
            ->because('modules must not depend on the application HTTP layer');
    }

    /**
     * @return array<string, string>
     */
    public static function moduleNamespaces(): array
    {
        $namespaces = [];

        foreach (glob(dirname(__DIR__, 2).'/modules/*', GLOB_ONLYDIR) ?: [] as $directory) {
            $module = basename($directory);
            $namespaces[$module] = self::MODULE_NAMESPACE.'\\'.$module;
        }

        ksort($namespaces);

        return $namespaces;
    }
}
