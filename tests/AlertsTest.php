<?php

use App\Enums\BackupFileStatus;
use App\Facades\Notifier;
use App\Models\Backup;
use App\Models\BackupFile;
use App\Models\Database;
use App\Models\Server;
use App\Models\StorageProvider;
use App\Notifications\GenericNotification;
use App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Console\AlertCommand;
use App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Support\Alerts;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Bus::fake();
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-12-17 13:40:00', 'UTC'));

    $this->database = Database::factory()->create(['server_id' => $this->server->id, 'name' => 'shop']);
});

function hourlyBackup(TestCase $test): Backup
{
    $backup = Backup::factory()->create([
        'server_id' => $test->server->id,
        'database_id' => $test->database->id,
        'storage_id' => StorageProvider::factory()->create(['user_id' => $test->user->id])->id,
        'interval' => '0 * * * *',
        'keep_backups' => 48,
    ]);
    $backup->forceFill(['created_at' => now()->subDays(3)])->saveQuietly();

    return $backup;
}

function fileAt(Backup $backup, string $at, BackupFileStatus $status = BackupFileStatus::CREATED): BackupFile
{
    $file = BackupFile::factory()->create(['backup_id' => $backup->id, 'status' => $status, 'size' => 120_000]);
    $file->forceFill(['created_at' => CarbonImmutable::parse($at, 'UTC')])->saveQuietly();

    return $file;
}

function alerts(TestCase $test): array
{
    return Alerts::check($test->server->fresh(), CarbonImmutable::now());
}

test('a late backup is reported once, and once more when it is fine again', function () {
    $backup = hourlyBackup($this);
    fileAt($backup, '2026-12-17 11:00:02');

    $sent = alerts($this);
    expect($sent)->toHaveCount(1)
        ->and($sent[0])->toContain('1 needs attention', 'shop: Backup late', '/servers/'.$this->server->id.'/backup-checks')
        ->and(alerts($this))->toBe([]);

    fileAt($backup, '2026-12-17 13:39:00');

    expect(alerts($this))->toBe(['Backups on '.$this->server->name.' are fine again: shop.'])
        ->and(alerts($this))->toBe([]);
});

test('a run in progress does not count as recovered', function () {
    $backup = hourlyBackup($this);
    fileAt($backup, '2026-12-17 11:00:02');
    alerts($this);

    $running = fileAt($backup, '2026-12-17 13:39:30', BackupFileStatus::CREATING);
    expect(alerts($this))->toBe([]);

    $running->delete();
    expect(alerts($this))->toBe([]);
});

test('a database without backups is reported after a day', function () {
    expect(alerts($this))->toBe([]);

    $this->travel(23)->hours();
    expect(alerts($this))->toBe([]);

    $this->travel(2)->hours();
    expect(alerts($this)[0] ?? '')->toContain('shop: No backup')
        ->and(alerts($this))->toBe([]);
});

test('a failed run is left to vito, which reports it itself', function () {
    fileAt(hourlyBackup($this), '2026-12-17 13:00:02', BackupFileStatus::FAILED);

    expect(alerts($this))->toBe([]);
});

test('nothing is sent for a server with alerts off', function () {
    fileAt(hourlyBackup($this), '2026-12-17 11:00:02');
    Alerts::toggle($this->server, false);

    expect(alerts($this))->toBe([]);
});

test('a message that could not be sent is tried again', function () {
    fileAt(hourlyBackup($this), '2026-12-17 11:00:02');
    Notifier::shouldReceive('send')->once()->andThrow(new RuntimeException('down'));
    expect(fn () => alerts($this))->toThrow(RuntimeException::class);

    Notifier::shouldReceive('send')->once()->withArgs(fn ($server, $message) => $message instanceof GenericNotification);
    expect(alerts($this))->toHaveCount(1);
});

test('the server is told apart from one whose project has no notification channel', function () {
    expect(Alerts::hasChannel($this->server))->toBeTrue();

    $this->notificationChannel->delete();
    expect(Alerts::hasChannel($this->server))->toBeFalse();
});

test('the command carries on after a server that fails', function () {
    Exceptions::fake();
    $other = Server::factory()->create(['user_id' => $this->user->id, 'project_id' => $this->user->current_project_id]);
    fileAt(hourlyBackup($this), '2026-12-17 11:00:02');
    $this->database = Database::factory()->create(['server_id' => $other->id, 'name' => 'blog']);
    $backup = hourlyBackup($this);
    $backup->forceFill(['server_id' => $other->id])->saveQuietly();
    fileAt($backup, '2026-12-17 11:00:02');

    $told = [];
    Notifier::shouldReceive('send')->twice()->andReturnUsing(function (Server $server) use (&$told, $other) {
        $told[] = $server->id;
        throw_unless($server->is($other), RuntimeException::class, 'down');
    });

    app(ConsoleKernel::class)->registerCommand(app(AlertCommand::class));
    $this->artisan('backup-checks:alert')->assertSuccessful();

    expect($told)->toBe([$this->server->id, $other->id]);
    Exceptions::assertReported(RuntimeException::class);
});
