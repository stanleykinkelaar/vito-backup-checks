<?php

declare(strict_types=1);

namespace App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Http;

use App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Support\Inspector;
use App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Support\Summary;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Not named or built as a controller: Vito's architecture tests reserve both for App\Http\Controllers.
 */
class BackupChecksPage
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $timezone = $user->timezone ?: 'UTC';
        $now = CarbonImmutable::now();

        $servers = Summary::visibleServers($user);
        $rows = (new Inspector($now, $timezone))->rows($servers);

        /** @var view-string $view */
        $view = 'vito-backup-checks::index';

        return view($view, [
            'project' => $user->currentProject,
            'servers' => $servers,
            'summary' => new Summary($rows, $now),
            'databases' => array_values(array_filter($rows, fn ($row): bool => $row->kind === 'database')),
            'paths' => array_values(array_filter($rows, fn ($row): bool => $row->kind === 'files')),
            'now' => $now,
            'timezone' => $timezone,
            'restoreDays' => Summary::RESTORE_DAYS,
        ]);
    }
}
