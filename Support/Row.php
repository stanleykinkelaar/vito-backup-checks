<?php

declare(strict_types=1);

namespace App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Support;

use App\Models\BackupFile;
use App\Models\Server;
use Carbon\CarbonImmutable;

/**
 * One line on the page: a database, or a path with file backups, and all its schedules.
 */
final readonly class Row
{
    /**
     * @param  list<ScheduleCheck>  $schedules
     */
    public function __construct(
        public string $kind,
        public string $name,
        public Server $server,
        public Status $status,
        public ?string $reason,
        public array $schedules,
    ) {}

    /**
     * The newest good file over all schedules: what you would restore today.
     */
    public function lastGood(): ?BackupFile
    {
        $files = array_filter(array_map(fn (ScheduleCheck $check): ?BackupFile => $check->lastGood, $this->schedules));
        usort($files, fn (BackupFile $a, BackupFile $b): int => $b->created_at <=> $a->created_at);

        return $files[0] ?? null;
    }

    public function lastGoodAt(): ?CarbonImmutable
    {
        $file = $this->lastGood();

        return $file?->created_at ? CarbonImmutable::instance($file->created_at) : null;
    }

    /**
     * Change of the newest file's size against the usual size of its schedule, in percent.
     */
    public function sizeChange(): ?int
    {
        $file = $this->lastGood();
        $check = $this->checkFor($file);

        if ($file?->size === null || ! $check?->medianSize) {
            return null;
        }

        return (int) round(($file->size - $check->medianSize) / $check->medianSize * 100);
    }

    /**
     * The newest restore of any file of this database or path: done by hand in Vito, for now.
     */
    public function lastRestore(): ?BackupFile
    {
        $files = array_filter(array_map(fn (ScheduleCheck $check): ?BackupFile => $check->lastRestore, $this->schedules));
        usort($files, fn (BackupFile $a, BackupFile $b): int => $b->restored_at <=> $a->restored_at);

        return $files[0] ?? null;
    }

    /**
     * Old files the storage provider refused to delete, over all schedules.
     */
    public function undeleted(): int
    {
        return array_sum(array_map(fn (ScheduleCheck $check): int => $check->undeleted, $this->schedules));
    }

    public function backupsUrl(): string
    {
        return url('/servers/'.$this->server->id.'/backups');
    }

    private function checkFor(?BackupFile $file): ?ScheduleCheck
    {
        foreach ($this->schedules as $check) {
            if ($file !== null && $check->lastGood?->is($file)) {
                return $check;
            }
        }

        return null;
    }
}
