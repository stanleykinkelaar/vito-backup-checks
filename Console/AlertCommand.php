<?php

declare(strict_types=1);

namespace App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Console;

use App\Models\Server;
use App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Support\Alerts;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

/**
 * Scheduled every 15 minutes by the plugin. It only reads Vito's own records.
 */
class AlertCommand extends Command
{
    protected $signature = 'backup-checks:alert';

    protected $description = 'Notify when backups stop arriving, shrink or are missing, and when they are fine again';

    public function handle(): int
    {
        foreach (Server::query()->orderBy('id')->get() as $server) {
            try {
                foreach (Alerts::check($server, CarbonImmutable::now()) as $message) {
                    $this->line($message);
                }
            } catch (Throwable $e) {
                // One server's problem must not silence the alerts of the others.
                report($e);
                $this->warn($server->name.': '.$e->getMessage());
            }
        }

        return self::SUCCESS;
    }
}
