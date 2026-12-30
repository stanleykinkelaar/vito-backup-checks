<?php

declare(strict_types=1);

namespace App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Support;

use App\Enums\BackupFileStatus;
use App\Enums\BackupStatus;
use App\Enums\BackupType;
use App\Models\Backup;
use App\Models\BackupFile;
use App\Models\Database;
use App\Models\Server;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * Reads Vito's own backup records and says, per database and per backed-up path, whether the
 * backups are there, running on time and of a normal size. It only reads; it never connects to a
 * server or to the storage provider.
 */
final class Inspector
{
    /** Number of earlier files the newest file's size is compared with. */
    public const int SIZE_WINDOW = 5;

    /** The newest file is flagged when it is smaller than this share of the usual size. */
    public const float SIZE_DROP = 0.5;

    /** Files below this size are too small for a size comparison to mean anything. */
    public const int MIN_SIZE = 1024;

    /** A run still "creating" after this long has hung. */
    public const int STUCK_HOURS = 2;

    /** A file counts for the expected run when it started at most this long before it. */
    private const int EARLY_MINUTES = 5;

    /** Statuses of a file whose dump or archive was made and uploaded. */
    private const array GOOD = [
        BackupFileStatus::CREATED,
        BackupFileStatus::RESTORING,
        BackupFileStatus::RESTORED,
        BackupFileStatus::RESTORE_FAILED,
    ];

    public function __construct(
        private readonly CarbonImmutable $now,
        private readonly string $timezone = 'UTC',
    ) {}

    public static function now(string $timezone = 'UTC'): self
    {
        return new self(CarbonImmutable::now(), $timezone);
    }

    /**
     * Every database on these servers, with or without backups, then every backed-up path; problems first.
     *
     * @param  Collection<int, Server>  $servers
     * @return list<Row>
     */
    public function rows(Collection $servers): array
    {
        $servers = $servers->keyBy('id');

        /** @var Collection<int, Backup> $backups */
        $backups = Backup::query()
            ->whereIn('server_id', $servers->keys())
            ->where(fn ($query) => $query->whereNull('status')->orWhere('status', '!=', BackupStatus::DELETING))
            ->orderBy('id')
            ->get();

        $files = $this->recentFiles($backups);
        $restores = $this->lastRestores($backups);
        $undeleted = $this->undeleted($backups);
        $checks = $backups->mapWithKeys(fn (Backup $backup): array => [
            $backup->id => $this->check($backup, $files->get($backup->id, collect()), $restores->get($backup->id), (int) $undeleted->get($backup->id, 0)),
        ]);

        $rows = [];

        $databases = Database::query()->whereIn('server_id', $servers->keys())->orderBy('name')->get();
        foreach ($databases as $database) {
            $schedules = $backups
                ->filter(fn (Backup $backup): bool => $backup->type === BackupType::DATABASE && $backup->database_id === $database->id)
                ->map(fn (Backup $backup): ScheduleCheck => $checks[$backup->id])
                ->values()
                ->all();

            $rows[] = $this->row('database', $database->name, $servers[$database->server_id], $schedules);
        }

        $backups
            ->filter(fn (Backup $backup): bool => $backup->type === BackupType::FILE)
            ->groupBy(fn (Backup $backup): string => $backup->server_id.'|'.$backup->path)
            ->each(function (Collection $group) use (&$rows, $checks, $servers): void {
                /** @var Backup $first */
                $first = $group->first();
                $schedules = $group->map(fn (Backup $backup): ScheduleCheck => $checks[$backup->id])->values()->all();
                $rows[] = $this->row('files', (string) $first->path, $servers[$first->server_id], $schedules);
            });

        usort($rows, fn (Row $a, Row $b): int => [$b->status->rank(), $a->kind, $a->name] <=> [$a->status->rank(), $b->kind, $b->name]);

        return $rows;
    }

    /**
     * @param  Collection<int, BackupFile>  $files  newest first
     */
    public function check(Backup $backup, Collection $files, ?BackupFile $lastRestore = null, int $undeleted = 0): ScheduleCheck
    {
        $schedule = new Schedule((string) $backup->interval);
        $latest = $files->first();
        $good = $files->filter(fn (BackupFile $file): bool => in_array($file->status, self::GOOD, true))->values();
        $lastGood = $good->first();
        $median = $this->medianSize($good->slice(1, self::SIZE_WINDOW));

        [$status, $reason] = $this->judge($backup, $schedule, $latest, $lastGood, $median, $good->count());

        return new ScheduleCheck($backup, $schedule, $status, $reason, $lastGood, $median, $lastRestore, $undeleted);
    }

    /**
     * @return array{Status, ?string}
     */
    private function judge(Backup $backup, Schedule $schedule, ?BackupFile $latest, ?BackupFile $lastGood, ?int $median, int $goodCount): array
    {
        if (! $backup->enabled) {
            return [Status::disabled(), 'Turned off in Vito'];
        }

        if (! $schedule->valid()) {
            return [Status::failing(), 'Interval "'.$backup->interval.'" is not a valid cron expression, so it never runs'];
        }

        if ($latest?->status === BackupFileStatus::FAILED) {
            $message = trim((string) $latest->message);

            return [Status::failing(), 'Last run failed '.$this->ago($latest).($message !== '' ? ': '.Str::limit($message, 160) : '')];
        }

        if ($latest?->status === BackupFileStatus::CREATING) {
            if ($this->startedAt($latest)->lessThan($this->now->subHours(self::STUCK_HOURS))) {
                return [Status::failing(), 'A run started '.$this->ago($latest).' and never finished'];
            }

            return [Status::running(), 'A run is in progress'];
        }

        $expected = $schedule->expectedRun($this->now);
        $createdAt = CarbonImmutable::instance($backup->created_at ?? $this->now);
        if ($expected !== null && $createdAt->lessThan($expected)) {
            $covered = $lastGood !== null && $this->startedAt($lastGood)->greaterThanOrEqualTo($expected->subMinutes(self::EARLY_MINUTES));

            if (! $covered) {
                return [Status::late(), $lastGood === null
                    ? 'No successful backup yet'
                    : 'No new backup since '.$this->ago($lastGood).', expected one at '.$expected->setTimezone($this->timezone)->format('j M H:i')];
            }
        }

        if ($goodCount >= 3 && $median !== null && $median >= self::MIN_SIZE && $lastGood?->size !== null && $lastGood->size < $median * self::SIZE_DROP) {
            return [Status::sizeDropped(), 'Newest file is '.Number::fileSize($lastGood->size, precision: 1).', usually '.Number::fileSize($median, precision: 1)];
        }

        return [Status::ok(), null];
    }

    /**
     * @param  list<ScheduleCheck>  $schedules
     */
    private function row(string $kind, string $name, Server $server, array $schedules): Row
    {
        if ($schedules === []) {
            return new Row($kind, $name, $server, Status::missing(), 'No backup schedule in Vito', []);
        }

        usort($schedules, fn (ScheduleCheck $a, ScheduleCheck $b): int => [$a->schedule->period(), $a->backup->id] <=> [$b->schedule->period(), $b->backup->id]);

        $enabled = array_values(array_filter($schedules, fn (ScheduleCheck $check): bool => $check->enabled()));
        $disabled = array_values(array_filter($schedules, fn (ScheduleCheck $check): bool => ! $check->enabled()));

        if ($enabled === []) {
            $reason = count($schedules) === 1 ? 'Its only schedule is turned off' : 'All '.count($schedules).' schedules are turned off';

            return new Row($kind, $name, $server, Status::disabled(), $reason, $schedules);
        }

        $worst = $enabled[0];
        foreach ($enabled as $check) {
            if ($check->status->rank() > $worst->status->rank()) {
                $worst = $check;
            }
        }

        $status = $worst->status;
        $reason = $worst->reason !== null ? $worst->schedule->describe($this->timezone).': '.$worst->reason : null;

        // One broken schedule while another one keeps making good backups: still protected, but needs attention.
        $working = array_filter($enabled, fn (ScheduleCheck $check): bool => $check->status->level() === 'ok');
        if ($status === Status::failing() && $working !== []) {
            $status = Status::partlyFailing();
            $reason .= '. '.implode(' and ', array_map(fn (ScheduleCheck $check): string => $check->schedule->describe($this->timezone), $working)).' '.(count($working) === 1 ? 'is' : 'are').' fine';
        }

        if ($disabled !== [] && $status->rank() < Status::partlyDisabled()->rank()) {
            $status = Status::partlyDisabled();
            $reason = implode(', ', array_map(fn (ScheduleCheck $check): string => $check->schedule->describe($this->timezone), $disabled)).' turned off';
        }

        $row = new Row($kind, $name, $server, $status, $reason, $schedules);
        $restore = $row->lastRestore();

        if ($restore?->status === BackupFileStatus::RESTORE_FAILED && $status->rank() < Status::restoreFailed()->rank()) {
            $row = new Row($kind, $name, $server, Status::restoreFailed(), 'Last restore into '.$restore->restored_to.' failed', $schedules);
        }

        return $row;
    }

    /**
     * The newest files of each backup, enough for the size comparison. Retention keeps this bounded.
     *
     * @param  Collection<int, Backup>  $backups
     * @return Collection<array-key, EloquentCollection<int, BackupFile>> keyed by backup id
     */
    private function recentFiles(Collection $backups): Collection
    {
        if ($backups->isEmpty()) {
            return collect();
        }

        return BackupFile::query()
            ->whereIn('backup_id', $backups->pluck('id'))
            ->whereNotIn('status', [BackupFileStatus::DELETING, BackupFileStatus::DELETE_FAILED])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy('backup_id')
            ->map(fn (Collection $files): Collection => $files->take(self::SIZE_WINDOW + 1)->values());
    }

    /**
     * @param  Collection<int, Backup>  $backups
     * @return Collection<int, BackupFile>
     */
    private function lastRestores(Collection $backups): Collection
    {
        if ($backups->isEmpty()) {
            return collect();
        }

        return BackupFile::query()
            ->whereIn('backup_id', $backups->pluck('id'))
            ->whereNotNull('restored_to')
            ->whereIn('status', [BackupFileStatus::RESTORED, BackupFileStatus::RESTORE_FAILED, BackupFileStatus::RESTORING])
            ->orderByDesc('restored_at')
            ->orderByDesc('id')
            ->get()
            ->unique('backup_id')
            ->keyBy('backup_id');
    }

    /**
     * Old files the storage provider refused to delete, which Vito retries every night.
     *
     * @param  Collection<int, Backup>  $backups
     * @return Collection<int, int> keyed by backup id
     */
    private function undeleted(Collection $backups): Collection
    {
        return BackupFile::query()
            ->whereIn('backup_id', $backups->pluck('id'))
            ->where('status', BackupFileStatus::DELETE_FAILED)
            ->pluck('backup_id')
            ->countBy();
    }

    /**
     * @param  Collection<int, BackupFile>  $files
     */
    private function medianSize(Collection $files): ?int
    {
        $sizes = $files->pluck('size')->filter(fn (mixed $size): bool => is_numeric($size))->map(fn (mixed $size): int => (int) $size)->sort()->values();

        if ($sizes->isEmpty()) {
            return null;
        }

        return (int) $sizes->median();
    }

    private function startedAt(BackupFile $file): CarbonImmutable
    {
        return CarbonImmutable::instance($file->created_at ?? $this->now);
    }

    private function ago(BackupFile $file): string
    {
        return $this->startedAt($file)->diffForHumans($this->now, CarbonInterface::DIFF_RELATIVE_TO_NOW);
    }
}
