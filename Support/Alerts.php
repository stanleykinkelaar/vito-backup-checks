<?php

declare(strict_types=1);

namespace App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Support;

use App\Facades\Notifier;
use App\Models\NotificationChannel;
use App\Models\Server;
use App\Notifications\GenericNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/**
 * Sends one message when a database or path gets a problem and one when it is over.
 *
 * Only problems Vito doesn't report itself are sent: it already notifies about a failed run, a run that never
 * finished and a failed restore. What was sent is kept in a file per server, so clearing the cache repeats nothing.
 */
final class Alerts
{
    /**
     * Status => hours it must last before it is sent. A database without backups is normal while someone is still
     * setting it up, and so is a schedule that is off for a moment.
     */
    private const array HOLD_HOURS = [
        'late' => 0,
        'size_dropped' => 0,
        'missing' => 24,
        'disabled' => 24,
    ];

    /** Problems listed in one message before it says "and N more". */
    private const int LISTED = 10;

    public static function enabled(Server $server): bool
    {
        return (bool) ($server->feature_data['backup-checks']['alerts'] ?? true);
    }

    public static function toggle(Server $server, bool $enabled): void
    {
        $data = $server->feature_data ?? [];
        $data['backup-checks']['alerts'] = $enabled;
        $server->feature_data = $data;
        $server->save();

        if (! $enabled) {
            Storage::disk('local')->delete(self::path($server));
        }
    }

    /**
     * Whether anybody receives the alerts, with the same rule as Vito's Notifier.
     */
    public static function hasChannel(Server $server): bool
    {
        $project = $server->project;

        return NotificationChannel::query()
            ->whereIn('user_id', $project->users()->whereNotNull('user_id')->select('user_id'))
            ->where(fn ($query) => $query->where('project_id', $project->id)->orWhereNull('project_id'))
            ->exists();
    }

    /**
     * Compares the server's backups with the last run and sends what changed.
     *
     * @return list<string> the messages sent
     */
    public static function check(Server $server, CarbonImmutable $now): array
    {
        if (! self::enabled($server)) {
            return [];
        }

        $old = self::read($server);
        $new = [];
        $problems = [];
        $recovered = [];

        foreach ((new Inspector($now))->rows(collect([$server])) as $row) {
            $key = $row->kind.'|'.$row->name;
            $before = $old[$key] ?? null;
            $status = $row->status->value;

            // A run in progress says nothing yet, and Vito reports the failures left out of HOLD_HOURS itself.
            // Either way an open alert stays open until the backups are really fine again.
            if ($row->status === Status::running() || ($row->status !== Status::ok() && ! isset(self::HOLD_HOURS[$status]))) {
                if ($before !== null) {
                    $new[$key] = $before;
                }

                continue;
            }

            if ($row->status === Status::ok()) {
                if ($before['sent'] ?? false) {
                    $recovered[] = $row->name;
                }

                continue;
            }

            $entry = ($before['status'] ?? null) === $status
                ? $before
                : ['status' => $status, 'since' => $now->toIso8601String(), 'sent' => false];

            if (! $entry['sent'] && CarbonImmutable::parse($entry['since'])->addHours(self::HOLD_HOURS[$status])->lessThanOrEqualTo($now)) {
                $entry['sent'] = true;
                $problems[] = $row->name.': '.$row->status->label().($row->reason ? ' ('.$row->reason.')' : '');
            }

            $new[$key] = $entry;
        }

        $messages = [];
        if ($problems !== []) {
            $messages[] = 'Backup checks on '.$server->name.': '.self::list($problems, "\n- ", ":\n- ")."\n".url('/servers/'.$server->id.'/backup-checks');
        }
        if ($recovered !== []) {
            $messages[] = 'Backups on '.$server->name.' are fine again: '.self::list($recovered, ', ').'.';
        }

        foreach ($messages as $message) {
            Notifier::send($server, new GenericNotification($message));
        }

        // Saved last, so a message that could not be sent is tried again on the next run.
        if ($new !== $old) {
            Storage::disk('local')->put(self::path($server), (string) json_encode($new, JSON_PRETTY_PRINT));
        }

        return $messages;
    }

    /**
     * @param  non-empty-list<string>  $items
     */
    private static function list(array $items, string $separator, string $start = ''): string
    {
        $count = count($items);
        $shown = array_slice($items, 0, self::LISTED);

        if ($count > self::LISTED) {
            $shown[] = 'and '.($count - self::LISTED).' more';
        }

        $what = $start === '' ? '' : $count.' '.($count === 1 ? 'needs' : 'need').' attention'.$start;

        return $what.implode($separator, $shown);
    }

    /**
     * @return array<string, array{status: string, since: string, sent: bool}>
     */
    private static function read(Server $server): array
    {
        $saved = json_decode((string) Storage::disk('local')->get(self::path($server)), true);

        return is_array($saved) ? $saved : [];
    }

    private static function path(Server $server): string
    {
        return 'backup-checks/alerts-'.$server->id.'.json';
    }
}
