<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\PrivateApi\Console;

use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiAccess;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiException;
use Illuminate\Console\Command;

final class RevokePrivateApiGrants extends Command
{
    public const string NAME = 'ft:private-api:revoke';

    protected $signature = 'ft:private-api:revoke
        {grant? : The grant id to revoke}
        {--all : Revoke every active grant and all of their tokens}
        {--reason= : The reason recorded in the audit log}';

    protected $description = 'Revoke one grant, or all of them, of the concealed invoice API without the admin interface';

    public function handle(PrivateApiAccess $access): int
    {
        $reason = trim((string) ($this->option('reason') ?: 'Revoked from the command line'));

        if ($this->option('all') === true) {
            $this->info(sprintf('Revoked %d grants.', $access->revokeAllGrants(null, $reason)));

            return self::SUCCESS;
        }

        $grant = $this->argument('grant');

        if (! is_scalar($grant) || ! ctype_digit((string) $grant)) {
            $this->error('Pass a grant id or --all.');

            return self::INVALID;
        }

        try {
            $access->revokeGrant((int) (string) $grant, null, $reason);
        } catch (PrivateApiException $exception) {
            $this->error('The grant could not be revoked: '.$exception->reason);

            return self::FAILURE;
        }

        $this->info('The grant and its tokens are revoked.');

        return self::SUCCESS;
    }
}
