<?php

declare(strict_types=1);

namespace App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Support;

use App\Models\Backup;
use App\Models\BackupFile;
use Carbon\CarbonImmutable;

/**
 * One backup schedule (a Vito "backup") and what its recent files say about it.
 */
final readonly class ScheduleCheck
{
    public function __construct(
        public Backup $backup,
        public Schedule $schedule,
        public Status $status,
        public ?string $reason,
        public ?BackupFile $lastGood,
        public ?int $medianSize,
        public ?BackupFile $lastRestore,
        public int $undeleted = 0,
    ) {}

    public function enabled(): bool
    {
        return (bool) $this->backup->enabled;
    }

    public function lastGoodAt(): ?CarbonImmutable
    {
        return $this->lastGood?->created_at ? CarbonImmutable::instance($this->lastGood->created_at) : null;
    }
}
