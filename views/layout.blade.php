<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ! $embedded && ($appearance ?? 'system') === 'dark'])>
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    {{-- Inside Vito, Vito itself keeps the dark class in step with its theme switch. --}}
    @unless ($embedded)
    <script>
        if ('{{ $appearance ?? 'system' }}' === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches) {
            document.documentElement.classList.add('dark');
        }
    </script>
    @endunless
    <title>{{ $title }} - {{ config('app.name', 'Vito') }}</title>
    <link rel="icon" href="{{ asset('favicon/favicon-96x96.png') }}" sizes="any" />
    <link rel="preconnect" href="https://fonts.bunny.net" />
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet" />
    <style>
        :root {
            --bg: oklch(1 0 0); --fg: oklch(0.145 0 0); --card: oklch(1 0 0); --muted: oklch(0.556 0 0);
            --border: oklch(0.922 0 0); --subtle: oklch(0.97 0 0); --primary: #5a5bc5;
            --warning-bg: oklch(0.97 0.05 85); --warning-fg: oklch(0.45 0.12 70);
            --danger-bg: oklch(0.96 0.03 25); --danger-fg: oklch(0.5 0.2 25);
            --ok-bg: oklch(0.96 0.04 150); --ok-fg: oklch(0.45 0.12 150);
        }
        html.dark {
            --link: #9a9bea;
            --bg: oklch(0.145 0 0); --fg: oklch(0.985 0 0); --card: oklch(0.18 0 0); --muted: oklch(0.708 0 0);
            --border: oklch(0.269 0 0); --subtle: oklch(0.205 0 0);
            --warning-bg: oklch(0.3 0.06 75); --warning-fg: oklch(0.88 0.12 85);
            --danger-bg: oklch(0.3 0.08 25); --danger-fg: oklch(0.85 0.1 25);
            --ok-bg: oklch(0.3 0.06 150); --ok-fg: oklch(0.85 0.1 150);
        }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); color: var(--fg); font: 14px/1.5 'Instrument Sans', ui-sans-serif, system-ui, sans-serif; }
        a { color: var(--link, var(--primary)); text-decoration: none; }
        a:hover { text-decoration: underline; }
        main { max-width: 1200px; margin: 0 auto; padding: 24px 16px 48px; }
        nav.crumbs { display: flex; gap: 8px; flex-wrap: wrap; color: var(--muted); font-size: 13px; margin-bottom: 16px; }
        header { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap; margin-bottom: 20px; }
        h1 { font-size: 20px; font-weight: 600; margin: 0; }
        h2 { font-size: 15px; font-weight: 600; margin: 0; padding: 14px 16px; border-bottom: 1px solid var(--border); }
        .muted { color: var(--muted); }
        .small { font-size: 12.5px; }
        .card { background: var(--card); border: 1px solid var(--border); border-radius: 12px; margin-bottom: 16px; overflow: hidden; }
        .card .body { padding: 14px 16px; }
        .tiles { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; margin-bottom: 16px; }
        .tile { background: var(--card); border: 1px solid var(--border); border-radius: 12px; padding: 14px 16px; }
        .tile b { display: block; font-size: 26px; font-weight: 600; line-height: 1.15; }
        .tile span { color: var(--muted); font-size: 13px; }
        .tile.ok b { color: var(--ok-fg); } .tile.warning b { color: var(--warning-fg); } .tile.danger b { color: var(--danger-fg); }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 10px 14px; border-bottom: 1px solid var(--border); vertical-align: top; }
        tr:last-child td { border-bottom: 0; }
        th { font-weight: 500; color: var(--muted); font-size: 13px; background: var(--subtle); white-space: nowrap; }
        td.nowrap { white-space: nowrap; }
        tr.problem td:first-child { box-shadow: inset 3px 0 0 var(--danger-fg); }
        tr.attention td:first-child { box-shadow: inset 3px 0 0 var(--warning-fg); }
        code, .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12.5px; }
        .badge { display: inline-flex; align-items: center; gap: 6px; padding: 1px 9px; border-radius: 999px; font-size: 12px; font-weight: 500; white-space: nowrap; background: var(--subtle); }
        .badge::before { content: ""; width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
        .badge.ok { background: var(--ok-bg); color: var(--ok-fg); }
        .badge.warning { background: var(--warning-bg); color: var(--warning-fg); }
        .badge.danger { background: var(--danger-bg); color: var(--danger-fg); }
        .reason { margin-top: 4px; font-size: 12.5px; color: var(--muted); max-width: 52ch; }
        th.col-status { min-width: 220px; }
        th.col-schedules { min-width: 330px; }
        .chips { display: flex; flex-wrap: wrap; gap: 5px; }
        .chip { display: inline-flex; align-items: center; gap: 5px; border: 1px solid var(--border); border-radius: 8px; padding: 1px 7px; font-size: 12px; white-space: nowrap; }
        .chip i { width: 6px; height: 6px; border-radius: 50%; background: var(--ok-fg); }
        .chip.warning i { background: var(--warning-fg); } .chip.danger i { background: var(--danger-fg); }
        .chip.off { color: var(--muted); text-decoration: line-through; }
        .chip.off i { background: var(--muted); }
        .up { color: var(--muted); } .down { color: var(--warning-fg); font-weight: 500; }
        .button { height: 28px; padding: 0 10px; border-radius: 8px; border: 1px solid var(--border); background: var(--card); color: var(--fg); font: inherit; font-size: 13px; font-weight: 500; cursor: pointer; }
        .button:hover { background: var(--subtle); }
        .alerts > div { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 10px 16px; border-bottom: 1px solid var(--border); }
        .alerts > div:last-child { border-bottom: 0; }
        .alerts form { margin: 0; }
        details.card > summary { padding: 14px 16px; font-size: 15px; font-weight: 600; cursor: pointer; }
        details.card[open] > summary { border-bottom: 1px solid var(--border); }
        .empty { padding: 32px 16px; text-align: center; color: var(--muted); }
        .rules { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); }
        .rules > div { padding: 12px 16px; border-bottom: 1px solid var(--border); font-size: 13px; }
        .rules p { margin: 4px 0 0; color: var(--muted); }
    </style>
</head>
<body>
<main>
    {{-- Inside Vito the message is already shown as a toast. --}}
    @if (! $embedded && session('success'))
        <div class="card"><div class="body">{{ session('success') }}</div></div>
    @endif

    @yield('content')
</main>
</body>
</html>
