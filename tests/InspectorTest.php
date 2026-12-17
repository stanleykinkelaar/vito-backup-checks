<?php

use App\Enums\BackupFileStatus;
use App\Models\Backup;
use App\Models\BackupFile;
use App\Models\Database;
use App\Models\Server;
use App\Models\StorageProvider;
use App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Support\Inspector;
use App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Support\Row;
use App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Support\Schedule;
use App\Vito\Plugins\Stanleykinkelaar\VitoBackupChecks\Support\Status;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Bus::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-17 13:40:00', 'UTC'));
    $this->storage = StorageProvider::factory()->create(['user_id' => $this->user->id]);
});

function backupDb(TestCase $test, string $name): Database
{
    return Database::factory()->create(['server_id' => $test->server->id, 'name' => $name]);
}

function schedule(TestCase $test, Database $database, string $interval = '0 * * * *', bool $enabled = true): Backup
{
    $backup = Backup::factory()->create([
        'server_id' => $test->server->id,
        'database_id' => $database->id,
        'storage_id' => $test->storage->id,
        'interval' => $interval,
        'keep_backups' => 48,
    ]);
    $backup->forceFill(['enabled' => $enabled, 'created_at' => now()->subDays(10)])->saveQuietly();

    return $backup;
}

function backupFile(Backup $backup, string $at, BackupFileStatus $status = BackupFileStatus::CREATED, ?int $size = 120_000, ?string $message = null): BackupFile
{
    $file = BackupFile::factory()->create(['backup_id' => $backup->id, 'status' => $status, 'size' => $size]);
    $file->forceFill(['created_at' => CarbonImmutable::parse($at, 'UTC'), 'message' => $message])->saveQuietly();

    return $file;
}

function rowFor(TestCase $test, string $name, string $timezone = 'UTC'): Row
{
    $rows = (new Inspector(CarbonImmutable::now(), $timezone))->rows(collect([$test->server->fresh()]));

    foreach ($rows as $row) {
        if ($row->name === $name) {
            return $row;
        }
    }

    throw new RuntimeException("No row for {$name}");
}

test('a database without any backup schedule is missing', function () {
    backupDb($this, 'prognose');

    $row = rowFor($this, 'prognose');

    expect($row->status)->toBe(Status::missing())
        ->and($row->reason)->toBe('No backup schedule in Vito');
});

test('a database whose only schedule is turned off has no working backup', function () {
    $schedule = schedule($this, backupDb($this, 'pond'), '0 0 1 * *', enabled: false);
    backupFile($schedule, '2026-12-09 14:15:49', size: 8208);

    $row = rowFor($this, 'pond');

    expect($row->status)->toBe(Status::disabled())
        ->and($row->status->level())->toBe('danger')
        ->and($row->reason)->toBe('Its only schedule is turned off');
});

test('an hourly backup that ran at the last full hour is ok', function () {
    $schedule = schedule($this, backupDb($this, 'assethive_production'));
    foreach (['09:00', '10:00', '11:00', '12:00', '13:00'] as $time) {
        backupFile($schedule, "2026-12-17 {$time}:02");
    }

    $row = rowFor($this, 'assethive_production');

    expect($row->status)->toBe(Status::ok())
        ->and($row->reason)->toBeNull()
        ->and($row->lastGoodAt()?->format('H:i'))->toBe('13:00')
        ->and($row->sizeChange())->toBe(0);
});

test('the run of the current hour gets 30 minutes before it counts as late', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-17 13:20:00', 'UTC'));
    $schedule = schedule($this, backupDb($this, 'duit'));
    backupFile($schedule, '2026-12-17 12:00:02');

    expect(rowFor($this, 'duit')->status)->toBe(Status::ok());
});

test('an hourly backup without a file since three hours ago is late', function () {
    $schedule = schedule($this, backupDb($this, 'kost'));
    backupFile($schedule, '2026-12-17 10:00:02');

    $row = rowFor($this, 'kost', 'Europe/Amsterdam');

    expect($row->status)->toBe(Status::late())
        ->and($row->reason)->toBe('Hourly: No new backup since 3 hours ago, expected one at 17 Dec 14:00');
});

test('a schedule created after its last expected run is not late yet', function () {
    $schedule = schedule($this, backupDb($this, 'guilder'), '30 0 * * *');
    $schedule->forceFill(['created_at' => now()->subHour()])->saveQuietly();

    expect(rowFor($this, 'guilder')->status)->toBe(Status::ok());
});

test('a failed newest run is failing and shows its message', function () {
    $schedule = schedule($this, backupDb($this, 'hub_production'));
    backupFile($schedule, '2026-12-17 12:00:02');
    backupFile($schedule, '2026-12-17 13:00:02', BackupFileStatus::FAILED, null, 'SSH command failed with an error');

    $row = rowFor($this, 'hub_production');

    expect($row->status)->toBe(Status::failing())
        ->and($row->reason)->toBe('Hourly: Last run failed 39 minutes ago: SSH command failed with an error');
});

test('a failing schedule next to a working one needs attention instead of counting as unprotected', function () {
    $database = backupDb($this, 'metacoach_production');
    $hourly = schedule($this, $database);
    backupFile($hourly, '2026-12-17 13:00:02');
    $monthly = schedule($this, $database, '45 0 1 * *');
    backupFile($monthly, '2026-12-06 13:53:06', BackupFileStatus::FAILED, null, 'SSH command failed with an error');

    $row = rowFor($this, 'metacoach_production', 'Europe/Amsterdam');

    expect($row->status)->toBe(Status::partlyFailing())
        ->and($row->status->level())->toBe('warning')
        ->and($row->reason)->toBe('Monthly 1st 01:45: Last run failed 1 week ago: SSH command failed with an error. Hourly is fine');
});

test('schedules are listed from frequent to rare', function () {
    $database = backupDb($this, 'pond');
    schedule($this, $database, '45 0 1 * *');
    schedule($this, $database, '30 0 * * *');
    schedule($this, $database);

    $row = rowFor($this, 'pond');

    expect(array_map(fn ($check): string => $check->backup->interval, $row->schedules))->toBe(['0 * * * *', '30 0 * * *', '45 0 1 * *']);
});

test('a run that is still creating is running, until it hangs', function () {
    $schedule = schedule($this, backupDb($this, 'zonnebloem'));
    backupFile($schedule, '2026-12-17 10:00:02');
    $running = backupFile($schedule, '2026-12-17 13:00:02', BackupFileStatus::CREATING);

    expect(rowFor($this, 'zonnebloem')->status)->toBe(Status::running());

    $running->forceFill(['created_at' => now()->subHours(3)])->saveQuietly();

    expect(rowFor($this, 'zonnebloem')->status)->toBe(Status::failing())
        ->and(rowFor($this, 'zonnebloem')->reason)->toBe('Hourly: A run started 3 hours ago and never finished');
});

test('a newest file under half the usual size is flagged', function () {
    $schedule = schedule($this, backupDb($this, 'dwk_production'));
    foreach (['09:00', '10:00', '11:00', '12:00'] as $time) {
        backupFile($schedule, "2026-12-17 {$time}:02", size: 10_000);
    }
    backupFile($schedule, '2026-12-17 13:00:02', size: 2_900);

    $row = rowFor($this, 'dwk_production');

    expect($row->status)->toBe(Status::sizeDropped())
        ->and($row->reason)->toBe('Hourly: Newest file is 2.8 KB, usually 9.8 KB')
        ->and($row->sizeChange())->toBe(-71);
});

test('small files are not compared on size', function () {
    $schedule = schedule($this, backupDb($this, 'prognose'));
    foreach (['10:00', '11:00', '12:00'] as $time) {
        backupFile($schedule, "2026-12-17 {$time}:02", size: 900);
    }
    backupFile($schedule, '2026-12-17 13:00:02', size: 100);

    expect(rowFor($this, 'prognose')->status)->toBe(Status::ok());
});

test('a turned off schedule next to working ones needs attention', function () {
    $database = backupDb($this, 'pond');
    backupFile(schedule($this, $database), '2026-12-17 13:00:02');
    schedule($this, $database, '45 0 1 * *', enabled: false);

    $row = rowFor($this, 'pond', 'Europe/Amsterdam');

    expect($row->status)->toBe(Status::partlyDisabled())
        ->and($row->status->level())->toBe('warning')
        ->and($row->reason)->toBe('Monthly 1st 01:45 turned off');
});

test('a failed restore is shown when the backups themselves are fine', function () {
    $schedule = schedule($this, backupDb($this, 'metacoach_production'));
    $file = backupFile($schedule, '2026-12-17 13:00:02', BackupFileStatus::RESTORE_FAILED);
    $file->forceFill(['restored_to' => 'restoretest', 'restored_at' => now()->subMinutes(10)])->saveQuietly();

    $row = rowFor($this, 'metacoach_production');

    expect($row->status)->toBe(Status::restoreFailed())
        ->and($row->lastRestore()?->is($file))->toBeTrue();
});

test('the last restore of any schedule is reported', function () {
    $database = backupDb($this, 'assethive_production');
    $hourly = schedule($this, $database);
    backupFile($hourly, '2026-12-17 12:00:02');
    $restored = backupFile($hourly, '2026-12-17 13:00:02', BackupFileStatus::RESTORED);
    $restored->forceFill(['restored_to' => 'restoretest_assethive_latest', 'restored_at' => now()->subMinutes(5)])->saveQuietly();

    $row = rowFor($this, 'assethive_production');

    expect($row->status)->toBe(Status::ok())
        ->and($row->lastRestore()?->restored_to)->toBe('restoretest_assethive_latest')
        ->and($row->lastGood()?->is($restored))->toBeTrue();
});

test('file backups are grouped per path and problems come first', function () {
    $ok = schedule($this, backupDb($this, 'aaa'));
    backupFile($ok, '2026-12-17 13:00:02');
    backupDb($this, 'zzz');

    foreach (['0 * * * *', '30 0 * * *'] as $interval) {
        $backup = Backup::factory()->create([
            'type' => 'file',
            'server_id' => $this->server->id,
            'storage_id' => $this->storage->id,
            'path' => '/home/hub/backups/hub-files',
            'interval' => $interval,
            'keep_backups' => 30,
        ]);
        $backup->forceFill(['created_at' => now()->subDays(10)])->saveQuietly();
        backupFile($backup, '2026-12-17 13:00:02');
        backupFile($backup, '2026-12-17 00:30:02');
    }

    $rows = (new Inspector(CarbonImmutable::now()))->rows(collect([$this->server->fresh()]));

    expect(array_map(fn (Row $row): string => $row->name.'='.$row->status->value, $rows))->toBe(['zzz=missing', 'aaa=ok', '/home/hub/backups/hub-files=ok'])
        ->and($rows[2]->kind)->toBe('files')
        ->and($rows[2]->schedules)->toHaveCount(2)
        ->and($rows[2]->status)->toBe(Status::ok());
});

test('databases on other servers are left out', function () {
    $other = Server::factory()->create(['user_id' => $this->user->id, 'project_id' => $this->user->current_project_id]);
    Database::factory()->create(['server_id' => $other->id, 'name' => 'elsewhere']);
    backupDb($this, 'here');

    $rows = (new Inspector(CarbonImmutable::now()))->rows(collect([$this->server->fresh()]));

    expect(array_map(fn (Row $row): string => $row->name, $rows))->toBe(['here']);
});

test('intervals read as the viewer sees them', function (string $interval, string $expected) {
    expect((new Schedule($interval))->describe('Europe/Amsterdam'))->toBe($expected);
})->with([
    ['0 * * * *', 'Hourly'],
    ['30 0 * * *', 'Daily 01:30'],
    ['45 0 1 * *', 'Monthly 1st 01:45'],
    ['0 3 * * 1', 'Weekly Mon 04:00'],
    ['*/15 * * * *', '*/15 * * * *'],
    ['not a cron', 'not a cron'],
]);
