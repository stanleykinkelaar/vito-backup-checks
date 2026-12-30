<?php

declare(strict_types=1);

namespace App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Http;

use App\Models\Backup;
use App\Models\Server;
use App\Plugins\PluginPage;
use App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Support\Alerts;
use App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Support\Inspector;
use App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Support\Summary;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Not named or built as a controller: Vito's architecture tests reserve both for App\Http\Controllers.
 */
class BackupChecksPage
{
    public function index(Request $request): View|Responsable
    {
        return $this->page($request, Summary::visibleServers($request->user()));
    }

    public function show(Request $request, Server $server): View|Responsable
    {
        Gate::authorize('viewAny', [Backup::class, $server]);

        return $this->page($request, collect([$server]), $server);
    }

    public function alerts(Request $request, Server $server): RedirectResponse
    {
        Gate::authorize('update', $server);

        $enabled = $request->boolean('enabled');
        Alerts::toggle($server, $enabled);

        return back()->with('success', 'Backup alerts are now '.($enabled ? 'on' : 'off').' for '.$server->name.'.');
    }

    /**
     * @param  Collection<int, Server>  $servers
     */
    private function page(Request $request, Collection $servers, ?Server $server = null): View|Responsable
    {
        $user = $request->user();
        $timezone = $user->timezone ?: 'UTC';
        $now = CarbonImmutable::now();
        $rows = (new Inspector($now, $timezone))->rows($servers);

        // Vito can show plugin pages between its own menus since the release after 4.4.0.
        $embedded = class_exists(PluginPage::class);

        $data = [
            'embedded' => $embedded,
            'server' => $server,
            'project' => $user->currentProject,
            'servers' => $servers,
            'summary' => new Summary($rows, $now),
            'databases' => array_values(array_filter($rows, fn ($row): bool => $row->kind === 'database')),
            'paths' => array_values(array_filter($rows, fn ($row): bool => $row->kind === 'files')),
            'now' => $now,
            'timezone' => $timezone,
            'restoreDays' => Summary::RESTORE_DAYS,
            'alerts' => $servers->map(fn (Server $item): array => [
                'server' => $item,
                'enabled' => Alerts::enabled($item),
                'canChange' => $user->can('update', $item),
            ])->all(),
            'hasChannel' => $servers->isEmpty() || Alerts::hasChannel($servers->first()),
        ];

        /** @var view-string $view */
        $view = 'vito-backup-checks::index';

        return $embedded
            ? PluginPage::make($view, $data)->title('Backup checks'.($server ? ' - '.$server->name : ''))
            : view($view, $data);
    }
}
