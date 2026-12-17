<?php

declare(strict_types=1);

namespace App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Support;

use Carbon\CarbonImmutable;
use Cron\CronExpression;
use Throwable;

/**
 * Reads a backup's cron interval the way Vito's `backups:run` does: in the app timezone (UTC).
 */
final class Schedule
{
    /**
     * A run gets this long to finish before its file counts as missing.
     */
    public const int GRACE_MINUTES = 30;

    private ?CronExpression $cron;

    public function __construct(public readonly string $interval)
    {
        try {
            $this->cron = CronExpression::isValidExpression($interval) ? new CronExpression($interval) : null;
        } catch (Throwable) {
            $this->cron = null;
        }
    }

    public function valid(): bool
    {
        return $this->cron !== null;
    }

    /**
     * The latest run that should have finished by now, or null for an invalid interval.
     */
    public function expectedRun(CarbonImmutable $now): ?CarbonImmutable
    {
        if ($this->cron === null) {
            return null;
        }

        $utc = $now->utc();
        $previous = CarbonImmutable::instance($this->cron->getPreviousRunDate($utc, 0, true, 'UTC'));

        if ($previous->addMinutes(self::GRACE_MINUTES)->greaterThan($utc)) {
            $previous = CarbonImmutable::instance($this->cron->getPreviousRunDate($previous, 0, false, 'UTC'));
        }

        return $previous;
    }

    /**
     * Seconds between two runs, to list schedules from frequent to rare. Invalid intervals sort last.
     */
    public function period(): int
    {
        if ($this->cron === null) {
            return PHP_INT_MAX;
        }

        $from = CarbonImmutable::parse('2026-01-01 00:00:00', 'UTC');
        $first = CarbonImmutable::instance($this->cron->getNextRunDate($from, 0, false, 'UTC'));
        $second = CarbonImmutable::instance($this->cron->getNextRunDate($from, 1, false, 'UTC'));

        return (int) $first->diffInSeconds($second, true);
    }

    /**
     * Short text for a chip, in the viewer's timezone: "Hourly", "Daily 01:30", "Monthly 1st 01:45".
     */
    public function describe(string $timezone = 'UTC'): string
    {
        $parts = preg_split('/\s+/', trim($this->interval));

        if ($this->cron === null || count($parts) !== 5) {
            return $this->interval;
        }

        [$minute, $hour, $day, $month, $weekday] = $parts;

        if (! ctype_digit($minute) || $month !== '*') {
            return $this->interval;
        }

        if ($hour === '*' && $day === '*' && $weekday === '*') {
            return 'Hourly';
        }

        if (! ctype_digit($hour)) {
            return $this->interval;
        }

        // The next run shows the time, and for monthly runs the day, as the viewer's clock reads it.
        $next = CarbonImmutable::instance($this->cron->getNextRunDate(CarbonImmutable::now('UTC'), 0, false, 'UTC'))
            ->setTimezone($timezone);
        $time = $next->format('H:i');

        if ($day === '*' && $weekday === '*') {
            return 'Daily '.$time;
        }

        if ($day === '*' && ctype_digit($weekday)) {
            return 'Weekly '.$next->format('D').' '.$time;
        }

        if (ctype_digit($day) && $weekday === '*') {
            return 'Monthly '.$next->format('jS').' '.$time;
        }

        return $this->interval;
    }
}
