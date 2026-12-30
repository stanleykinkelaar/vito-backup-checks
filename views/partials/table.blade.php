@php
    use Illuminate\Support\Number;
    use Illuminate\Support\Str;
@endphp
<div class="table-wrap">
    <table>
        <tr>
            <th>{{ $nameLabel }}</th>
            <th class="col-status">Status</th>
            <th class="col-schedules">Schedules</th>
            <th>Last backup</th>
            <th>Size</th>
            <th>Restore test</th>
            <th></th>
        </tr>
        @foreach ($rows as $row)
            @php
                $level = $row->status->level();
                $last = $row->lastGood();
                $restore = $row->lastRestore();
                $change = $row->sizeChange();
            @endphp
            <tr @class(['problem' => $level === 'danger', 'attention' => $level === 'warning'])>
                <td>
                    @if ($row->kind === 'files')
                        <b>{{ basename($row->name) }}</b>
                        <div class="small muted">@unless ($server){{ $row->server->name }}<br>@endunless<span class="mono" title="{{ $row->name }}">{{ dirname($row->name) }}</span></div>
                    @else
                        <b>{{ $row->name }}</b>
                        @unless ($server)<div class="small muted">{{ $row->server->name }}</div>@endunless
                    @endif
                </td>
                <td>
                    <span class="badge {{ $level }}">{{ $row->status->label() }}</span>
                    @if ($row->reason)
                        <div class="reason">{{ $row->reason }}</div>
                    @endif
                    @if ($row->undeleted() > 0)
                        <div class="reason">{{ $row->undeleted() }} old {{ Str::plural('file', $row->undeleted()) }} could not be deleted from storage</div>
                    @endif
                </td>
                <td>
                    @if ($row->schedules === [])
                        <span class="muted">—</span>
                    @else
                        <div class="chips">
                            @foreach ($row->schedules as $check)
                                <span @class(['chip', 'off' => ! $check->enabled(), $check->status->level() => $check->enabled()])
                                      title="{{ $check->status->label() }}{{ $check->reason ? ': '.$check->reason : '' }} · keeps {{ $check->backup->keep_backups }} files · cron {{ $check->backup->interval }} (UTC)">
                                    <i></i>{{ $check->schedule->describe($timezone) }}
                                </span>
                            @endforeach
                        </div>
                    @endif
                </td>
                <td class="nowrap">
                    @if ($last)
                        <span title="{{ $last->created_at->copy()->setTimezone($timezone)->format('j M Y H:i') }}">{{ $last->created_at->diffForHumans() }}</span>
                    @else
                        <span class="muted">never</span>
                    @endif
                </td>
                <td class="nowrap">
                    @if ($last?->size !== null)
                        {{ Number::fileSize($last->size, precision: 1) }}
                        @if ($change !== null && $change !== 0)
                            <span class="{{ $change < 0 ? 'down' : 'up' }}">{{ $change > 0 ? '+' : '−' }}{{ abs($change) }}%</span>
                        @endif
                    @else
                        <span class="muted">—</span>
                    @endif
                </td>
                <td class="nowrap">
                    @if ($restore?->restored_at)
                        <span title="Restored into {{ $restore->restored_to }} at {{ $restore->restored_at->copy()->setTimezone($timezone)->format('j M Y H:i') }}">{{ $restore->restored_at->copy()->setTimezone($timezone)->format('j M') }}</span>
                        @if ($restore->status === \App\Enums\BackupFileStatus::RESTORE_FAILED)
                            <span class="badge danger">failed</span>
                        @endif
                    @else
                        <span class="muted">never</span>
                    @endif
                </td>
                <td class="nowrap"><a href="{{ $row->backupsUrl() }}">Backups →</a></td>
            </tr>
        @endforeach
    </table>
</div>
