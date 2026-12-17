<?php

declare(strict_types=1);

namespace App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Actions;

use App\DTOs\DynamicField;
use App\DTOs\DynamicForm;
use App\ServerFeatures\Action;
use App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Support\Row;
use App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Support\Summary;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Throwable;

class Overview extends Action
{
    /** Problems listed in the dialog before it says "and N more". */
    private const int LISTED = 5;

    public function name(): string
    {
        return 'Backup status';
    }

    public function active(): bool
    {
        return true;
    }

    /**
     * Vito builds this whenever it serializes a server, so it uses plain URLs (route() would throw on every
     * server page if the plugin routes were ever missing) and never lets an error escape.
     */
    public function form(): ?DynamicForm
    {
        try {
            $summary = $this->summary();

            $status = DynamicField::make('status')
                ->alert()
                ->label($summary['sentence'])
                ->link('Open backup checks', url('/backup-checks'));

            if ($summary['problems'] === []) {
                $status->description('Every database and backed-up path has a recent backup. ');
            } else {
                // Vito's alert knows only one highlighted type, so problems and warnings both get it.
                $status->description(implode(' · ', $summary['problems']).'. ')
                    ->options(['type' => 'warning']);
            }

            return DynamicForm::make([$status]);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    public function handle(Request $request): void
    {
        try {
            $request->session()->flash('success', Summary::forServer($this->server)->sentence().'. Details: '.url('/backup-checks'));
        } catch (Throwable $e) {
            report($e);
            $request->session()->flash('error', 'Reading the backups failed: '.$e->getMessage());
        }
    }

    /**
     * Cached for a few minutes, because Vito builds every server's Features forms whenever it lists servers.
     * Only strings go into the cache: Vito's cache refuses to unserialize objects.
     *
     * @return array{sentence: string, problems: list<string>}
     */
    private function summary(): array
    {
        $timezone = auth()->user()?->timezone ?: 'UTC';
        $key = 'backup-checks.summary.'.$this->server->id.'.'.$timezone;

        $cached = Cache::get($key);
        if (is_array($cached) && is_string($cached['sentence'] ?? null) && is_array($cached['problems'] ?? null)) {
            return $cached;
        }

        $summary = Summary::forServer($this->server);
        $problems = array_values(array_filter($summary->rows, fn (Row $row): bool => $row->status->level() !== 'ok'));

        $lines = array_map(
            fn (Row $row): string => $row->name.': '.$row->status->label().($row->reason ? ' ('.$row->reason.')' : ''),
            array_slice($problems, 0, self::LISTED),
        );
        if (count($problems) > self::LISTED) {
            $lines[] = 'and '.(count($problems) - self::LISTED).' more';
        }

        $result = ['sentence' => $summary->sentence(), 'problems' => $lines];
        Cache::put($key, $result, now()->addMinutes(5));

        return $result;
    }
}
