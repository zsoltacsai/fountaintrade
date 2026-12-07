<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Notifications\UpdateNotice;
use App\Updates\UpdateStatusReader;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\Notification;

final class UpdatesSync extends Command
{
    public const string NAME = 'ft:updates:sync';

    protected $signature = self::NAME;

    protected $description = 'Notify the platform administrators about new releases and failed updates once';

    public function handle(UpdateStatusReader $status, Cache $cache): int
    {
        /** @var list<string> $recipients */
        $recipients = config('platform.admins');

        if ($recipients === []) {
            return self::SUCCESS;
        }

        $sent = 0;
        $failures = (array) config('updates.notify_statuses');
        $last = $status->current()['last_result'] ?? null;

        if (is_array($last) && in_array($last['status'] ?? null, $failures, true) && is_string($last['deploy_id'] ?? null)) {
            $key = 'updates.notified.result.'.$last['deploy_id'];

            if ($cache->add($key, true, CarbonImmutable::now()->addDays(30))) {
                $this->send($recipients, 'failed', (string) ($last['to_version'] ?? ''), (string) ($last['message'] ?? ''));
                $sent++;
            }
        }

        $installable = null;

        foreach ((array) ($status->available()['releases'] ?? []) as $release) {
            if (is_array($release) && ($release['installable'] ?? false) === true) {
                $installable = $release;

                break;
            }
        }

        if (is_array($installable) && is_string($installable['version'] ?? null)) {
            $key = 'updates.notified.available.'.$installable['version'];

            if ($cache->add($key, true, CarbonImmutable::now()->addDays(90))) {
                $detail = ($installable['requires_maintenance'] ?? false) === true
                    ? __('admin.updates.mail.maintenance')
                    : '';
                $this->send($recipients, 'available', $installable['version'], $detail);
                $sent++;
            }
        }

        $this->line((string) $sent.' notification(s) sent.');

        return self::SUCCESS;
    }

    /**
     * @param  list<string>  $recipients
     */
    private function send(array $recipients, string $kind, string $version, string $detail): void
    {
        Notification::route('mail', $recipients)->notify(new UpdateNotice($kind, $version, mb_substr($detail, 0, 300)));
    }
}
