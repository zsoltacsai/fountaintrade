<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Console;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\InvalidInvoice;
use FountainTrade\Invoicing\Invoices\ResolveUncertainInvoice;
use Illuminate\Console\Command;
use Throwable;

final class ResolveUncertainInvoiceCommand extends Command
{
    public const string NAME = 'ft:invoicing:resolve-uncertain';

    protected $signature = 'ft:invoicing:resolve-uncertain
        {invoice : The invoice identifier}
        {--operator= : Who resolves it (recorded in the audit log)}
        {--reason= : Why (recorded in the audit log)}
        {--revert-to-draft : Return the invoice to a draft; only after checking that no provider document exists}
        {--confirm-issued : Mark the invoice issued from a provider document checked by hand}
        {--provider-invoice-id= : Provider document identifier for --confirm-issued}
        {--invoice-number= : Provider invoice number for --confirm-issued}
        {--invoice-date= : Provider invoice date (Y-m-d) for --confirm-issued}';

    protected $description = 'Resolve an invoice that stays uncertain after the provider operation, with an audit entry';

    public function handle(ResolveUncertainInvoice $resolver): int
    {
        $operator = trim((string) $this->option('operator'));
        $reason = trim((string) $this->option('reason'));
        $revert = $this->option('revert-to-draft') === true;
        $confirm = $this->option('confirm-issued') === true;

        if ($operator === '' || $reason === '' || $revert === $confirm) {
            $this->error('Give --operator, --reason and exactly one of --revert-to-draft or --confirm-issued.');

            return self::FAILURE;
        }

        $invoiceId = (int) $this->argument('invoice');

        try {
            if ($revert) {
                $resolver->revertToDraft($invoiceId, $operator, $reason);
                $this->info('The invoice is a draft again.');

                return self::SUCCESS;
            }

            $date = $this->invoiceDate();
            $providerId = trim((string) $this->option('provider-invoice-id'));
            $number = trim((string) $this->option('invoice-number'));

            if ($date === null || $providerId === '' || $number === '') {
                $this->error('--confirm-issued needs --provider-invoice-id, --invoice-number and a Y-m-d --invoice-date.');

                return self::FAILURE;
            }

            $resolver->confirmIssued($invoiceId, $providerId, $number, $date, $operator, $reason);
            $this->info('The invoice is marked issued.');

            return self::SUCCESS;
        } catch (InvalidInvoice $exception) {
            $this->error('The invoice cannot be resolved: '.$exception->reason.'.');
        } catch (Throwable $exception) {
            $this->error('The invoice cannot be resolved: '.$exception::class.'.');
        }

        return self::FAILURE;
    }

    private function invoiceDate(): ?CarbonImmutable
    {
        $value = (string) $this->option('invoice-date');
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        return $date?->format('Y-m-d') === $value ? $date : null;
    }
}
