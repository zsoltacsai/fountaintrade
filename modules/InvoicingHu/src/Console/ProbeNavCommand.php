<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Console;

use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserSettingsDirectory;
use FountainTrade\InvoicingHu\Nav\NavCallResult;
use FountainTrade\InvoicingHu\Nav\NavClient;
use FountainTrade\InvoicingHu\Nav\NavEndpoint;
use FountainTrade\InvoicingHu\Nav\NavSoftwareInvalid;
use Illuminate\Console\Command;

final class ProbeNavCommand extends Command
{
    public const string NAME = 'ft:invoicing-hu:probe';

    protected $signature = self::NAME.' {operation : token or taxpayer} {--tenant= : Tenant id whose stored test credentials are used} {--taxpayer= : 8-digit tax number to look up (taxpayer only)}';

    protected $description = 'Send one read-only request to the NAV Online Számla TEST host with the stored test credentials of a tenant and print the classified outcome.';

    public function handle(ManagesTenantContext $tenants, TenantContext $context, NavTechnicalUserSettingsDirectory $directory, NavClient $client): int
    {
        $operation = (string) $this->argument('operation');
        $tenant = $this->option('tenant');
        $taxpayer = $this->option('taxpayer');

        if (! in_array($operation, ['token', 'taxpayer'], true) || ! is_string($tenant) || preg_match('/^[1-9][0-9]*$/D', $tenant) !== 1) {
            $this->components->error('Use the operation "token" or "taxpayer" and a numeric --tenant.');

            return self::INVALID;
        }

        if ($operation === 'taxpayer' && (! is_string($taxpayer) || preg_match('/^[0-9]{8}$/D', $taxpayer) !== 1)) {
            $this->components->error('The taxpayer operation needs --taxpayer with an 8-digit tax number.');

            return self::INVALID;
        }

        if (! $context->exists($tenant)) {
            $this->components->error('Unknown tenant.');

            return self::FAILURE;
        }

        try {
            $call = $tenants->runAs($tenant, function () use ($directory, $client, $operation, $taxpayer): ?NavCallResult {
                $credentials = $directory->credentials(NavEnvironment::Test);

                if ($credentials === null || ! $credentials->configured()) {
                    return null;
                }

                if ($operation === 'token') {
                    return $client->tokenExchange(NavEnvironment::Test, $credentials)->call;
                }

                return $client->queryTaxpayer(NavEnvironment::Test, $credentials, (string) $taxpayer)->call;
            });
        } catch (NavSoftwareInvalid $invalid) {
            $this->components->error('The NAV software data is not usable: '.$invalid->reason);

            return self::FAILURE;
        }

        if ($call === null) {
            $this->components->error('The tenant has no complete test credentials.');

            return self::FAILURE;
        }

        $this->line('host: '.NavEndpoint::TEST_HOST);
        $this->line('operation: '.$operation);
        $this->line('outcome: '.$call->outcome->value);
        $this->line('error_code: '.($call->errorCode ?? '-'));
        $this->line('http_status: '.($call->httpStatus ?? '-'));
        $this->line('request_id: '.$call->requestId);

        return $call->succeeded() ? self::SUCCESS : self::FAILURE;
    }
}
