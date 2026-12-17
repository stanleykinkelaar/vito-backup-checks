@extends('vito-backup-checks::layout', ['title' => 'Backup checks'])

@section('content')
    <nav class="crumbs">
        <a href="{{ url('/servers') }}">← Servers</a>
    </nav>

    <header>
        <div>
            <h1>Backup checks</h1>
            <div class="muted">
                {{ $project?->name }} · {{ count($databases) }} {{ \Illuminate\Support\Str::plural('database', count($databases)) }}, {{ count($paths) }} backed-up {{ \Illuminate\Support\Str::plural('path', count($paths)) }}
                · read from Vito's backup records {{ $now->setTimezone($timezone)->format('H:i') }}
            </div>
        </div>
    </header>

    <div class="tiles">
        <div class="tile ok"><b>{{ $summary->count('ok') }}</b><span>with recent backups</span></div>
        <div class="tile warning"><b>{{ $summary->count('warning') }}</b><span>need attention</span></div>
        <div class="tile danger"><b>{{ $summary->count('danger') }}</b><span>without a working backup</span></div>
        <div class="tile"><b>{{ $summary->restoreTested() }}</b><span>restore-tested in the last {{ $restoreDays }} days</span></div>
    </div>

    <div class="card">
        <h2>Databases</h2>
        @if ($databases === [])
            <div class="empty">No databases on the servers in this project.</div>
        @else
            @include('vito-backup-checks::partials.table', ['rows' => $databases, 'nameLabel' => 'Database'])
        @endif
    </div>

    @if ($paths !== [])
        <div class="card">
            <h2>File backups</h2>
            @include('vito-backup-checks::partials.table', ['rows' => $paths, 'nameLabel' => 'Path'])
        </div>
    @endif

    <div class="card">
        <h2>What the statuses mean</h2>
        <div class="rules">
            <div><span class="badge danger">No backup</span><p>The database has no backup schedule in Vito.</p></div>
            <div><span class="badge danger">All off</span><p>It has schedules, but every one is turned off, so nothing runs.</p></div>
            <div><span class="badge danger">Failing</span><p>The newest run failed, or started over 2 hours ago and never finished, and no other schedule makes good backups.</p></div>
            <div><span class="badge warning">Schedule failing</span><p>One schedule fails (often the monthly one after a failed first run) while another keeps making good backups.</p></div>
            <div><span class="badge warning">Backup late</span><p>The schedule should have made a file by now (30 minutes after its run time) and did not.</p></div>
            <div><span class="badge warning">Size dropped</span><p>The newest file is less than half the usual size of the 5 before it: a dump may be empty or cut short.</p></div>
            <div><span class="badge warning">Schedule off</span><p>Other schedules run, but one is turned off (for example the monthly one).</p></div>
            <div><span class="badge warning">Restore failed</span><p>The last restore of one of its files failed in Vito.</p></div>
            <div><span class="badge ok">OK</span><p>Every schedule that is on made its last file on time, at a normal size.</p></div>
        </div>
        <div class="body small muted">
            Restore test shows the last time a file was restored in Vito (Backups → file → Restore). A backup only
            proves itself when it comes back: restore into a spare database now and then. Times are in {{ $timezone }}.
        </div>
    </div>
@endsection
