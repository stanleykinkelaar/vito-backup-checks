<?php

use App\Enums\BackupFileStatus;
use App\Models\Backup;
use App\Models\BackupFile;
use App\Models\Database;
use App\Models\Project;
use App\Models\Server;
use App\Models\StorageProvider;
use App\Models\User;
use App\Plugins\RegisterViews;
use App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Actions\Overview;
use App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Plugin;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Bus::fake();
    Cache::flush();
    $this->travelTo(CarbonImmutable::parse('2026-12-17 13:40:00', 'UTC'));

    (new Plugin)->boot();
    foreach (RegisterViews::get() as $name => $path) {
        View::addNamespace($name, $path);
    }

    $storage = StorageProvider::factory()->create(['user_id' => $this->user->id]);

    $assethive = Database::factory()->create(['server_id' => $this->server->id, 'name' => 'assethive_production']);
    $backup = Backup::factory()->create([
        'server_id' => $this->server->id,
        'database_id' => $assethive->id,
        'storage_id' => $storage->id,
        'interval' => '0 * * * *',
        'keep_backups' => 48,
    ]);
    $backup->forceFill(['created_at' => now()->subDays(3)])->saveQuietly();
    $file = BackupFile::factory()->create(['backup_id' => $backup->id, 'status' => BackupFileStatus::RESTORED, 'size' => 121_307]);
    $file->forceFill([
        'created_at' => CarbonImmutable::parse('2026-12-17 13:00:02', 'UTC'),
        'restored_to' => 'restoretest_assethive_latest',
        'restored_at' => now()->subMinutes(5),
    ])->saveQuietly();

    Database::factory()->create(['server_id' => $this->server->id, 'name' => 'prognose']);
});

test('the page lists every database with its status, problems first', function () {
    $this->actingAs($this->user)
        ->get('/backup-checks')
        ->assertOk()
        ->assertSeeInOrder(['Backup checks', 'prognose', 'No backup', 'assethive_production', 'OK'])
        ->assertSee('118.5 KB')
        ->assertSee('restoretest_assethive_latest')
        ->assertSee('restore-tested in the last 30 days')
        ->assertSee(url('/servers/'.$this->server->id.'/backups'), false);
});

test('the page shows only servers of the current project', function () {
    $project = Project::factory()->create();
    $foreign = Server::factory()->create(['project_id' => $project->id, 'user_id' => User::factory()->create()->id]);
    Database::factory()->create(['server_id' => $foreign->id, 'name' => 'someone_elses_db']);

    $this->actingAs($this->user)
        ->get('/backup-checks')
        ->assertOk()
        ->assertDontSee('someone_elses_db');
});

test('guests are sent to the login page', function () {
    $this->get('/backup-checks')->assertRedirect();
});

test('the Features tab summarises the server and links to the page', function () {
    $form = (new Overview($this->server))->form()?->toArray();
    $field = $form['fields'][0] ?? $form[0] ?? null;

    expect($field['label'])->toBe('2 databases: 1 OK, 1 problem')
        ->and($field['description'])->toContain('prognose: No backup (No backup schedule in Vito)')
        ->and($field['options'])->toBe(['type' => 'warning'])
        ->and($field['link']['url'])->toBe(url('/backup-checks'));
});

test('the Features tab still works when its summary comes from a cache that refuses objects', function () {
    config(['cache.stores.array.serialize' => true, 'cache.serializable_classes' => false]);
    Cache::forgetDriver('array');

    $first = (new Overview($this->server))->form()?->toArray();
    $second = (new Overview($this->server))->form()?->toArray();

    expect($second)->toBe($first)
        ->and($second['fields'][0]['label'] ?? $second[0]['label'])->toBe('2 databases: 1 OK, 1 problem');
});
