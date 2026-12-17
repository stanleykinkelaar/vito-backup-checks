<?php

declare(strict_types=1);

namespace App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Support;

use App\Models\Backup;
use App\Models\Server;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Counts over a set of rows, for the tiles on the page and the alert in a server's Features tab.
 */
final readonly class Summary
{
    /** A restore counts as a recent test for this many days. */
    public const int RESTORE_DAYS = 30;

    /**
     * @param  list<Row>  $rows
     */
    public function __construct(public array $rows, public CarbonImmutable $now) {}

    /**
     * The servers of the user's current project whose backups the user may see.
     *
     * @return Collection<int, Server>
     */
    public static function visibleServers(User $user): Collection
    {
        if ($user->currentProject === null) {
            return collect();
        }

        return $user->currentProject->servers()
            ->orderBy('name')
            ->get()
            ->filter(fn (Server $server): bool => $user->can('viewAny', [Backup::class, $server]))
            ->values();
    }

    /**
     * Cached for a few minutes: Vito builds every server's Features forms whenever it lists servers.
     */
    public static function forServer(Server $server): self
    {
        $timezone = auth()->user()?->timezone ?: 'UTC';
        $rows = Cache::remember(
            'backup-checks.server.'.$server->id.'.'.$timezone,
            now()->addMinutes(5),
            fn (): array => Inspector::now($timezone)->rows(collect([$server])),
        );

        return new self($rows, CarbonImmutable::now());
    }

    public function count(string $level): int
    {
        return count(array_filter($this->rows, fn (Row $row): bool => $row->status->level() === $level));
    }

    public function restoreTested(): int
    {
        $since = $this->now->subDays(self::RESTORE_DAYS);

        return count(array_filter($this->rows, function (Row $row) use ($since): bool {
            $restore = $row->lastRestore();

            return $restore?->restored_at !== null && CarbonImmutable::instance($restore->restored_at)->greaterThanOrEqualTo($since);
        }));
    }

    public function worst(): Status
    {
        return Status::worst(...array_map(fn (Row $row): Status => $row->status, $this->rows));
    }

    /**
     * "18 databases, 2 paths: 17 OK, 1 needs attention, 2 problems".
     */
    public function sentence(): string
    {
        $databases = count(array_filter($this->rows, fn (Row $row): bool => $row->kind === 'database'));
        $paths = count($this->rows) - $databases;

        $what = array_filter([
            $databases > 0 ? $databases.' '.($databases === 1 ? 'database' : 'databases') : null,
            $paths > 0 ? $paths.' backed-up '.($paths === 1 ? 'path' : 'paths') : null,
        ]);

        if ($what === []) {
            return 'No databases or file backups on this server';
        }

        $counts = array_filter([
            $this->count('ok') > 0 ? $this->count('ok').' OK' : null,
            $this->count('warning') > 0 ? $this->count('warning').' '.($this->count('warning') === 1 ? 'needs' : 'need').' attention' : null,
            $this->count('danger') > 0 ? $this->count('danger').' '.($this->count('danger') === 1 ? 'problem' : 'problems') : null,
        ]);

        return implode(', ', $what).': '.implode(', ', $counts);
    }
}
