<?php

declare(strict_types=1);

namespace App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Support;

/**
 * The outcome of a check, from good to bad. Rows are sorted on rank so problems come first.
 *
 * A class rather than an enum: Vito's architecture tests allow enums only in App\Enums. There is one
 * instance per status, so statuses can be compared with ===.
 */
final class Status
{
    /** @var array<string, array{string, string}> value => [label, level], ordered from good to bad */
    private const array STATUSES = [
        'ok' => ['OK', 'ok'],
        'running' => ['Running', 'ok'],
        'size_dropped' => ['Size dropped', 'warning'],
        'partly_disabled' => ['Schedule off', 'warning'],
        'restore_failed' => ['Restore failed', 'warning'],
        'late' => ['Backup late', 'warning'],
        'partly_failing' => ['Schedule failing', 'warning'],
        'failing' => ['Failing', 'danger'],
        'disabled' => ['All off', 'danger'],
        'missing' => ['No backup', 'danger'],
    ];

    /** @var array<string, self> */
    private static array $instances = [];

    private function __construct(public readonly string $value) {}

    public static function from(string $value): self
    {
        if (! isset(self::STATUSES[$value])) {
            throw new \ValueError("Unknown backup check status: {$value}");
        }

        return self::$instances[$value] ??= new self($value);
    }

    public static function ok(): self
    {
        return self::from('ok');
    }

    public static function running(): self
    {
        return self::from('running');
    }

    public static function sizeDropped(): self
    {
        return self::from('size_dropped');
    }

    public static function partlyDisabled(): self
    {
        return self::from('partly_disabled');
    }

    public static function restoreFailed(): self
    {
        return self::from('restore_failed');
    }

    public static function late(): self
    {
        return self::from('late');
    }

    public static function partlyFailing(): self
    {
        return self::from('partly_failing');
    }

    public static function failing(): self
    {
        return self::from('failing');
    }

    public static function disabled(): self
    {
        return self::from('disabled');
    }

    public static function missing(): self
    {
        return self::from('missing');
    }

    public function label(): string
    {
        return self::STATUSES[$this->value][0];
    }

    /**
     * ok, warning or danger: the colour on the page.
     */
    public function level(): string
    {
        return self::STATUSES[$this->value][1];
    }

    public function rank(): int
    {
        return (int) array_search($this->value, array_keys(self::STATUSES), true);
    }

    public static function worst(Status ...$statuses): self
    {
        $worst = self::ok();

        foreach ($statuses as $status) {
            if ($status->rank() > $worst->rank()) {
                $worst = $status;
            }
        }

        return $worst;
    }
}
