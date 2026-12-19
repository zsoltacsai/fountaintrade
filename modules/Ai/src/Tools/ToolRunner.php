<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tools;

use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccess;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccessKind;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccessLog;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Auth\AuthManager;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Log;
use Throwable;

final readonly class ToolRunner
{
    public const string MODULE = 'ai';

    public const string FLAG = 'ai.tools';

    private const int DEFAULT_STRING_CAP = 500;

    public function __construct(
        private ToolRegistry $registry,
        private Container $container,
        private ManagesTenantContext $tenants,
        private FeatureFlags $features,
        private Entitlements $entitlements,
        private TenantPermissions $permissions,
        private AuthManager $auth,
        private ToolLimiter $limiter,
        private ToolCallRecorder $calls,
        private PersonalDataAccessLog $accessLog,
        private ActiveCall $active,
    ) {}

    /**
     * @param  array<array-key, mixed>  $input
     */
    public function run(Principal $principal, string $toolName, array $input): ToolResult
    {
        return $this->tenants->runAs(
            $principal->tenantId,
            fn (): ToolResult => $this->logged($principal, $toolName, $input),
        );
    }

    /**
     * @param  array<array-key, mixed>  $input
     */
    private function logged(Principal $principal, string $toolName, array $input): ToolResult
    {
        $started = hrtime(true);
        $class = $this->registry->classOf($toolName);
        $definition = $this->registry->definition($toolName);

        $result = $class === null || $definition === null
            ? ToolResult::invalid('unknown_tool')
            : $this->guarded($principal, $definition, $class, $input);

        try {
            $this->calls->record($principal, $definition, $input, $result, intdiv((int) (hrtime(true) - $started), 1_000_000));
        } catch (Throwable $exception) {
            Log::warning('ai.call_log_failed', ['tool' => $definition->name ?? ToolCallRecorder::UNKNOWN_TOOL, 'exception' => $exception::class]);

            return ToolResult::error('call_log_failed');
        }

        return $result;
    }

    /**
     * @param  class-string<Tool>  $class
     * @param  array<array-key, mixed>  $input
     */
    private function guarded(Principal $principal, ToolDefinition $definition, string $class, array $input): ToolResult
    {
        $denial = $this->denial($principal, $definition);

        if ($denial !== null) {
            return ToolResult::denied($denial);
        }

        $retryAfter = $this->limiter->retryAfter($principal);

        if ($retryAfter !== null) {
            return ToolResult::limited('rate_limited', $retryAfter);
        }

        $violations = InputSchema::violations($definition->inputSchema, $input);

        if ($violations !== []) {
            return ToolResult::invalid('invalid_input', $violations);
        }

        $arguments = [];

        foreach ($input as $key => $value) {
            if (is_string($key)) {
                $arguments[$key] = $value;
            }
        }

        try {
            $result = $this->finalise($definition, $this->active->during($principal, fn (): ToolOutput => $this->container->make($class)->execute($arguments)));
        } catch (InvalidToolInput $exception) {
            return ToolResult::invalid('invalid_input', $exception->fields);
        } catch (Throwable $exception) {
            Log::warning('ai.tool_failed', ['tool' => $definition->name, 'exception' => $exception::class]);

            return ToolResult::error('tool_failed');
        }

        return $this->accessLogged($principal, $definition, $input, $result);
    }

    /**
     * @param  array<array-key, mixed>  $input
     */
    private function accessLogged(Principal $principal, ToolDefinition $definition, array $input, ToolResult $result): ToolResult
    {
        if ($definition->personalSubject === null || $result->rows === []) {
            return $result;
        }

        try {
            $this->accessLog->record(new PersonalDataAccess(
                kind: PersonalDataAccessKind::Listed,
                subjectType: $definition->personalSubject,
                subjectId: null,
                count: count($result->rows),
                purpose: 'ai_tool:'.$definition->name,
                fields: $definition->outputFields,
                filtered: $input !== [],
                tenantId: $principal->tenantId,
                actorId: $principal->userId,
            ));
        } catch (Throwable $exception) {
            Log::warning('ai.access_log_failed', ['tool' => $definition->name, 'exception' => $exception::class]);

            return ToolResult::error('access_log_failed');
        }

        return $result;
    }

    private function denial(Principal $principal, ToolDefinition $definition): ?string
    {
        $context = new FeatureContext($principal->tenantId, $principal->userId);

        foreach (array_unique([self::FLAG, $definition->flag]) as $flag) {
            if (! $this->features->active($flag, $context)) {
                return 'feature_disabled';
            }
        }

        foreach (array_unique([self::MODULE, $definition->module]) as $module) {
            if (! $this->entitlements->hasModule($module)) {
                return 'module_not_entitled';
            }
        }

        if (! $principal->surface->allows($definition->risk)) {
            return 'surface_denied';
        }

        if (! $principal->allows($definition->risk)) {
            return 'scope_denied';
        }

        $user = $this->user($principal->userId);

        if ($user === null) {
            return 'permission_denied';
        }

        $this->permissions->forget();

        foreach ($definition->permissions as $permission) {
            if (! $this->permissions->allows($user, $permission)) {
                return 'permission_denied';
            }
        }

        return null;
    }

    private function user(int $userId): ?Authenticatable
    {
        $guard = config('auth.defaults.guard');
        $provider = config('auth.guards.'.(is_string($guard) ? $guard : 'web').'.provider');

        return $this->auth->createUserProvider(is_string($provider) ? $provider : null)?->retrieveById($userId);
    }

    private function finalise(ToolDefinition $definition, ToolOutput $output): ToolResult
    {
        $rows = array_slice($output->rows, 0, $definition->maxRows);
        $truncated = $output->truncated || count($output->rows) > $definition->maxRows;
        $untrusted = [];

        $rows = array_map(function (array $row) use ($definition, &$untrusted): array {
            return $this->clean($definition, $row, $untrusted);
        }, $rows);

        return new ToolResult(
            ToolOutcome::Ok,
            rows: $rows,
            summary: $this->clean($definition, $output->summary, $untrusted),
            truncated: $truncated,
            untrustedFields: $untrusted,
        );
    }

    /**
     * @param  array<array-key, mixed>  $fields
     * @param  list<string>  $untrusted
     * @return array<string, scalar|null>
     */
    private function clean(ToolDefinition $definition, array $fields, array &$untrusted): array
    {
        $clean = [];

        foreach ($definition->outputFields as $name) {
            if (! array_key_exists($name, $fields) || (! is_scalar($fields[$name]) && $fields[$name] !== null)) {
                continue;
            }

            $value = $fields[$name];

            if (is_string($value)) {
                $isText = isset($definition->textFields[$name]);
                $value = mb_substr(
                    (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value),
                    0,
                    $definition->textFields[$name] ?? self::DEFAULT_STRING_CAP,
                );

                if ($isText && ! in_array($name, $untrusted, true)) {
                    $untrusted[] = $name;
                }
            }

            $clean[$name] = $value;
        }

        return $clean;
    }
}
