<?php

declare(strict_types=1);

namespace App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks;

use App\Plugins\AbstractPlugin;
use App\Plugins\RegisterServerFeature;
use App\Plugins\RegisterServerFeatureAction;
use App\Plugins\RegisterViews;
use App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Actions\Overview;
use App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Http\BackupChecksPage;
use Illuminate\Support\Facades\Route;
use Throwable;

class Plugin extends AbstractPlugin
{
    protected string $name = 'Backup Checks';

    protected string $description = 'One page that shows, per database and backed-up path, whether its backups exist, are on time and of a normal size';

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

            if (! Route::has('backup-checks.index')) {
                Route::middleware(['web', 'auth', 'has-project'])->group(function (): void {
                    Route::get('/backup-checks', [BackupChecksPage::class, 'index'])
                        ->name('backup-checks.index');
                });

                // Names given after a route is added are only indexed on refresh, and Route::has() reads that index.
                Route::getRoutes()->refreshNameLookups();
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
