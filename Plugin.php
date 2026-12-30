<?php

declare(strict_types=1);

namespace App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks;

use App\Plugins\AbstractPlugin;
use App\Plugins\RegisterCommand;
use App\Plugins\RegisterNavigationItem;
use App\Plugins\RegisterServerFeature;
use App\Plugins\RegisterServerFeatureAction;
use App\Plugins\RegisterViews;
use App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Actions\Overview;
use App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Console\AlertCommand;
use App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Http\BackupChecksPage;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Throwable;

class Plugin extends AbstractPlugin
{
    protected string $name = 'Backup Checks';

    protected string $description = 'Shows per database and backed-up path whether its backups exist, are on time and of a normal size, and alerts you when they are not';

    /**
     * Vito disables a plugin that throws during boot, so registration failures are reported instead.
     *
     * Registrations live in config, so `php artisan optimize` caches them and the next boot starts with them
     * present. The feature and its action are each registered only when missing, because the core registrars
     * throw "already exists" otherwise, and the routes are guarded so a cached route list is not doubled.
     */
    public function boot(): void
    {
        try {
            RegisterViews::make('vito-backup-checks')
                ->path(__DIR__.'/views')
                ->register();

            $features = config('server.features') ?? [];

            if (! isset($features['backup-checks'])) {
                RegisterServerFeature::make('backup-checks')
                    ->label('Backup checks')
                    ->description('Whether every database and backed-up path has recent, normal-sized backups')
                    ->register();
            }

            if (! isset(config('server.features.backup-checks.actions')['overview'])) {
                RegisterServerFeatureAction::make('backup-checks', 'overview')
                    ->label('Backup status')
                    ->handler(Overview::class)
                    ->register();
            }

            if (! in_array(AlertCommand::class, RegisterCommand::get(), true)) {
                RegisterCommand::make(AlertCommand::class)->register();
            }

            $this->schedule();
            $this->routes();
            $this->navigation();
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function routes(): void
    {
        // The newest route: a route list cached by an older version of the plugin lacks it.
        if (Route::has('backup-checks.alerts')) {
            return;
        }

        Route::middleware(['web', 'auth', 'has-project'])->group(function (): void {
            Route::get('/backup-checks', [BackupChecksPage::class, 'index'])
                ->name('backup-checks.index');
            Route::get('/servers/{server}/backup-checks', [BackupChecksPage::class, 'show'])
                ->name('backup-checks.show');
            Route::post('/servers/{server}/backup-checks/alerts', [BackupChecksPage::class, 'alerts'])
                ->name('backup-checks.alerts');
        });

        // Names given after a route is added are only indexed on refresh, and Route::has() reads that index.
        Route::getRoutes()->refreshNameLookups();
    }

    /**
     * Menu items exist since Vito 4.4.0. Vito empties the list on every boot, so nothing is cached here.
     */
    private function navigation(): void
    {
        if (! class_exists(RegisterNavigationItem::class) || isset(RegisterNavigationItem::get()['backup-checks'])) {
            return;
        }

        // Straight after Vito's own Backups: 250 in the main menu, 100 in the server menu.
        RegisterNavigationItem::make('backup-checks')
            ->label('Backup checks')
            ->url('/backup-checks')
            ->icon('shield-check')
            ->order(260)
            ->register();

        RegisterNavigationItem::make('backup-checks-server')
            ->label('Backup checks')
            ->url('/servers/{server}/backup-checks')
            ->icon('shield-check')
            ->order(110)
            ->server()
            ->register();
    }

    /**
     * Plugins boot after the console kernel has defined its schedule, so the command is added when the schedule
     * is resolved by schedule:run (or straight away if it already was). The container flag keeps a second boot
     * from scheduling it twice.
     */
    private function schedule(): void
    {
        if (app()->bound('backup-checks.scheduled')) {
            return;
        }
        app()->instance('backup-checks.scheduled', true);

        $add = function (Schedule $schedule): void {
            $schedule->command('backup-checks:alert')->everyFifteenMinutes()->withoutOverlapping(30);
        };

        if (app()->resolved(Schedule::class)) {
            $add(app(Schedule::class));
        } else {
            app()->afterResolving(Schedule::class, $add);
        }
    }
}
