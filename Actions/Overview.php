<?php

declare(strict_types=1);

namespace App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Actions;

use App\DTOs\DynamicField;
use App\DTOs\DynamicForm;
use App\ServerFeatures\Action;
use App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Support\Row;
use App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Support\Summary;
use Illuminate\Http\Request;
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
            $summary = Summary::forServer($this->server);
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        $status = DynamicField::make('status')
            ->alert()
            ->label($summary->sentence())
            ->link('Open backup checks', url('/backup-checks'));

        $problems = array_values(array_filter($summary->rows, fn (Row $row): bool => $row->status->level() !== 'ok'));

        if ($problems === []) {
            $status->description('Every database and backed-up path has a recent backup. ');
        } else {
            $lines = array_map(
                fn (Row $row): string => $row->name.': '.$row->status->label().($row->reason ? ' ('.$row->reason.')' : ''),
                array_slice($problems, 0, self::LISTED),
            );
            if (count($problems) > self::LISTED) {
                $lines[] = 'and '.(count($problems) - self::LISTED).' more';
            }
            // Vito's alert knows only one highlighted type, so problems and warnings both get it.
            $status->description(implode(' · ', $lines).'. ')
                ->options(['type' => 'warning']);
        }

        return DynamicForm::make([$status]);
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
}
