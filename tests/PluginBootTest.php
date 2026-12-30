<?php

use App\Plugins\RegisterNavigationItem;
use App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Actions\Overview;
use App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Plugin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $features = config('server.features') ?? [];
    Arr::forget($features, 'backup-checks');
    config(['server.features' => $features]);

    Exceptions::fake();
});

test('booting twice registers the feature, action and route once without reporting', function () {
    (new Plugin)->boot();
    (new Plugin)->boot();

    Exceptions::assertNothingReported();

    expect(config('server.features.backup-checks.label'))->toBe('Backup checks')
        ->and(array_keys(config('server.features.backup-checks.actions')))->toBe(['overview'])
        ->and(config('server.features.backup-checks.actions.overview.handler'))->toBe(Overview::class)
        ->and(Route::has('backup-checks.index'))->toBeTrue()
        ->and(collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => $route->uri() === 'backup-checks'))->toHaveCount(1);
});

test('boot adds the action when the cached config has the feature without it', function () {
    config(['server.features.backup-checks' => [
        'label' => 'Backup checks',
        'description' => 'Whether every database and backed-up path has recent, normal-sized backups',
    ]]);

    (new Plugin)->boot();

    Exceptions::assertNothingReported();

    expect(config('server.features.backup-checks.actions.overview.handler'))->toBe(Overview::class);
});

test('boot adds the pages to the main and server menus, once', function () {
    config(['plugins.navigation_items' => []]);

    (new Plugin)->boot();
    (new Plugin)->boot();

    Exceptions::assertNothingReported();

    expect(collect(config('plugins.navigation_items'))->map(fn (array $item) => [$item['location'], $item['url']])->all())->toBe([
        'backup-checks' => ['main', '/backup-checks'],
        'backup-checks-server' => ['server', '/servers/{server}/backup-checks'],
    ]);
})->skip(! class_exists(RegisterNavigationItem::class), 'Menu items need Vito 4.4.0');
