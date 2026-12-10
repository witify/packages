@php
    /** @var list<\Witify\Devops\ValueObjects\DeveloperToolData> $tools */
    /** @var \Witify\Devops\ValueObjects\ApplicationInfoData $application */
    /** @var \Witify\Devops\ValueObjects\HealthSummaryData $health */
    /** @var list<\Witify\Devops\ValueObjects\HealthCheckData> $checks */
    /** @var list<\Witify\Devops\ValueObjects\IntegrationData> $integrations */
    /** @var bool $sentryTestEnabled */
    /** @var \Witify\Devops\ValueObjects\EchoClientConfigData|null $echo */
    $checks = $checks ?? [];
    $integrations = $integrations ?? [];
    $onOff = fn (bool $value): string => __('devops::console.application.' . ($value ? 'on' : 'off'));
    $yesNo = fn (bool $value): string => __('devops::console.application.' . ($value ? 'yes' : 'no'));
    // What stands for a value the server does not know.
    $none = '—';
    $statuses = ['ok', 'warning', 'failed', 'crashed', 'skipped'];
    $needingAttention = count(array_filter($checks, fn ($check): bool => ! $check->passes()));
    // The scheduler runs the checks every minute: results older than five minutes say it stopped.
    $healthIsStale = $health->hasResults() && $health->checkedAt->getTimestamp() < now()->getTimestamp() - 300;
    $sentryEventId = session(\Witify\Devops\Http\Controllers\SentryTestController::FLASH_KEY);
    $sentryOutcome = session(\Witify\Devops\Http\Controllers\SentryTestController::FLASH_OUTCOME)
        ?? ($sentryEventId === null ? null : \Witify\Devops\ValueObjects\SentryTestResultData::SENT);
    $icons = [
        'health' => ['color' => 'red', 'body' => '<path fill="currentColor" d="M2 6.342a3.375 3.375 0 0 1 6-2.088a3.375 3.375 0 0 1 5.997 2.26c-.063 2.134-1.618 3.76-2.955 4.784a14.4 14.4 0 0 1-2.676 1.61q-.031.015-.05.022l-.014.006l-.004.002h-.002a.75.75 0 0 1-.592.001h-.002l-.004-.003l-.015-.006a6 6 0 0 1-.232-.107a14.4 14.4 0 0 1-2.535-1.557C3.564 10.22 1.999 8.558 1.999 6.38z"/>'],
        'pulse' => ['color' => 'blue', 'body' => '<path fill="currentColor" fill-rule="evenodd" d="M9.58 1.077a.75.75 0 0 1 .405.82L9.165 6h4.085a.75.75 0 0 1 .567 1.241l-6.5 7.5a.75.75 0 0 1-1.302-.638L6.835 10H2.75a.75.75 0 0 1-.567-1.241l6.5-7.5a.75.75 0 0 1 .897-.182" clip-rule="evenodd"/>'],
        'horizon' => ['color' => 'purple', 'body' => '<path fill="currentColor" d="M8.372 1.349a.75.75 0 0 0-.744 0l-4.81 2.748L8 7.131l5.182-3.034zM14 5.357L8.75 8.43v6.005l4.872-2.784A.75.75 0 0 0 14 11zm-6.75 9.078V8.43L2 5.357V11c0 .27.144.518.378.651z"/>'],
        'telescope' => ['color' => 'purple', 'body' => '<g fill="currentColor"><path d="M8 9.5a1.5 1.5 0 1 0 0-3a1.5 1.5 0 0 0 0 3"/><path fill-rule="evenodd" d="M1.38 8.28a.87.87 0 0 1 0-.566a7.003 7.003 0 0 1 13.238.006a.87.87 0 0 1 0 .566A7.003 7.003 0 0 1 1.379 8.28M11 8a3 3 0 1 1-6 0a3 3 0 0 1 6 0" clip-rule="evenodd"/></g>'],
        'logs' => ['color' => 'gray', 'body' => '<path fill="currentColor" fill-rule="evenodd" d="M4 2a1.5 1.5 0 0 0-1.5 1.5v9A1.5 1.5 0 0 0 4 14h8a1.5 1.5 0 0 0 1.5-1.5V6.621a1.5 1.5 0 0 0-.44-1.06L9.94 2.439A1.5 1.5 0 0 0 8.878 2zm1 5.75A.75.75 0 0 1 5.75 7h4.5a.75.75 0 0 1 0 1.5h-4.5A.75.75 0 0 1 5 7.75m0 3a.75.75 0 0 1 .75-.75h4.5a.75.75 0 0 1 0 1.5h-4.5a.75.75 0 0 1-.75-.75" clip-rule="evenodd"/>'],
        'default' => ['color' => 'gray', 'body' => '<path fill="currentColor" fill-rule="evenodd" d="M4.78 4.97a.75.75 0 0 1 0 1.06L2.81 8l1.97 1.97a.75.75 0 1 1-1.06 1.06l-2.5-2.5a.75.75 0 0 1 0-1.06l2.5-2.5a.75.75 0 0 1 1.06 0m6.44 0a.75.75 0 0 0 0 1.06L13.19 8l-1.97 1.97a.75.75 0 1 0 1.06 1.06l2.5-2.5a.75.75 0 0 0 0-1.06l-2.5-2.5a.75.75 0 0 0-1.06 0M8.856 2.008a.75.75 0 0 1 .636.848l-1.5 10.5a.75.75 0 0 1-1.484-.212l1.5-10.5a.75.75 0 0 1 .848-.636" clip-rule="evenodd"/>'],
    ];
    $chevronIcon = '<path fill="currentColor" fill-rule="evenodd" d="M6.22 4.22a.75.75 0 0 1 1.06 0l3.25 3.25a.75.75 0 0 1 0 1.06l-3.25 3.25a.75.75 0 0 1-1.06-1.06L8.94 8L6.22 5.28a.75.75 0 0 1 0-1.06" clip-rule="evenodd"/>';
    $refreshIcon = '<path fill="currentColor" fill-rule="evenodd" d="M13.836 2.477a.75.75 0 0 1 .75.75v3.182a.75.75 0 0 1-.75.75h-3.182a.75.75 0 0 1 0-1.5h1.37l-.84-.841a4.5 4.5 0 0 0-7.08.932a.75.75 0 0 1-1.3-.75a6 6 0 0 1 9.44-1.242l.842.84V3.227a.75.75 0 0 1 .75-.75m-.911 7.5A.75.75 0 0 1 13.199 11a6 6 0 0 1-9.44 1.241l-.84-.84v1.371a.75.75 0 0 1-1.5 0V9.591a.75.75 0 0 1 .75-.75H5.35a.75.75 0 0 1 0 1.5H3.98l.841.841a4.5 4.5 0 0 0 7.08-.932a.75.75 0 0 1 1.025-.273" clip-rule="evenodd"/>';
    $activityIcon = '<path fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M1.75 8h2.5l2-5.25l3.5 10.5l2-5.25h2.5"/>';
    $serverIcon ='<path fill="currentColor" d="M3.665 3.588A2 2 0 0 1 5.622 2h4.754a2 2 0 0 1 1.958 1.588l1.098 5.218a3.5 3.5 0 0 0-1.433-.306H4a3.5 3.5 0 0 0-1.433.306z"/><path fill="currentColor" fill-rule="evenodd" d="M4 10a2 2 0 1 0 0 4h8a2 2 0 1 0 0-4zm8 2.75a.75.75 0 1 0 0-1.5a.75.75 0 0 0 0 1.5M9.75 12a.75.75 0 1 1-1.5 0a.75.75 0 0 1 1.5 0" clip-rule="evenodd"/>';
    $broadcastIcon = '<path fill="currentColor" d="M3.05 3.05a7 7 0 0 0 0 9.9a.75.75 0 1 1-1.06 1.06a8.5 8.5 0 0 1 0-12.02a.75.75 0 0 1 1.06 1.06m9.9-1.06a8.5 8.5 0 0 1 0 12.02a.75.75 0 1 1-1.06-1.06a7 7 0 0 0 0-9.9a.75.75 0 0 1 1.06-1.06M5.172 5.172a4 4 0 0 0 0 5.656a.75.75 0 0 1-1.06 1.06a5.5 5.5 0 0 1 0-7.777a.75.75 0 0 1 1.06 1.061m5.656-1.06a5.5 5.5 0 0 1 0 7.777a.75.75 0 1 1-1.06-1.061a4 4 0 0 0 0-5.656a.75.75 0 0 1 1.06-1.06M8 9a1 1 0 1 0 0-2a1 1 0 0 0 0 2"/>';
    $echoClient = $echo === null ? [] : array_merge($echo->toArray(), [
        'auth_endpoint' => url('/broadcasting/auth'),
        'send_url' => route('devops.console.echo_test'),
        'csrf_token' => csrf_token(),
    ]);
    $echoLabels = [
        'socket' => __('devops::console.echo.socket', ['state' => ':state']),
        'connected' => __('devops::console.echo.connected'),
        'connecting' => __('devops::console.echo.connecting'),
        'disconnected' => __('devops::console.echo.disconnected'),
        'sent' => __('devops::console.echo.sent', ['channel' => ':channel']),
        'received' => __('devops::console.echo.received'),
        'error' => __('devops::console.echo.error', ['status' => ':status']),
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>{{ __('devops::console.title') }} · {{ $application->name }}</title>
    <style>
        /* The look of Navark: its colours, its 13px interface size, its hairlines and its status dots, in light and in dark. */
        :root {
            color-scheme: light;
            --bg-sub: #efeff0; --bg-base: #f9f9fa; --bg-shade: #e9e9ea; --bg-hover: #efeff0; --bg-elevated: #ffffff;
            --border: #dedede; --border-faint: #e9e9e9; --border-elevated: #e3e3e3;
            --label-title: #1b1b1b; --label-base: #2f2f31; --label-muted: #5c5c5e; --label-faint: #9c9d9f;
            --primary: #0071e9; --primary-hover: #0062d4; --primary-label: #fcfeff; --focus: #0071e9;
            --green: #008e09; --red: #e2253b; --orange: #cf4608; --yellow: #947100; --blue: #007eff; --purple: #4e6dfb;
            --green-dot: #43bc58; --red-dot: #f34e52; --orange-dot: #ff7235; --yellow-dot: #f0bf00; --gray-dot: #9c9d9f;
            --green-soft: #e3f5e6;
            --shadow: 0 1px 2px #0000000a;
        }
        @media (prefers-color-scheme: dark) {
            :root {
                color-scheme: dark;
                --bg-sub: #09090a; --bg-base: #111212; --bg-shade: #151617; --bg-hover: #191a1b; --bg-elevated: #19191b;
                --border: #232325; --border-faint: #1a1b1d; --border-elevated: #2a2b2e;
                --label-title: #fefffe; --label-base: #e2e3e5; --label-muted: #949597; --label-faint: #565658;
                --primary-hover: #1c7cf9;
                --green: #3de261; --red: #ff8583; --orange: #ff9958; --yellow: #edbf0a; --blue: #00ceff; --purple: #8b9cff;
                --gray-dot: #565658;
                --green-soft: #12301a;
                --shadow: none;
            }
        }
        * { box-sizing: border-box; }
        html { -webkit-text-size-adjust: 100%; }
        body {
            margin: 0; padding: 8px; min-height: 100vh; background: var(--bg-sub); color: var(--label-base);
            font: 450 13px/1.5 "Inter Variable", Inter, "SF Pro Display", -apple-system, system-ui, "Segoe UI", Roboto, sans-serif;
            -webkit-font-smoothing: antialiased; font-feature-settings: "cv01", "ss03";
        }
        main { max-width: 920px; margin: 0 auto; padding: 28px 32px 48px; background: var(--bg-base); border: 1px solid var(--border); border-radius: 12px; }
        header { display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 12px; margin-bottom: 4px; }
        h1 { margin: 0; color: var(--label-title); font-size: 20px; font-weight: 600; letter-spacing: -0.16px; line-height: 1.4; }
        h2 { margin: 0; color: var(--label-title); font-size: 13px; font-weight: 550; }
        p { margin: 0; }
        a { color: var(--primary); text-decoration: none; }
        a:hover { text-decoration: underline; }
        a:focus-visible, button:focus-visible, input:focus-visible { outline: 2px solid var(--focus); outline-offset: 2px; }
        code, .mono { font-family: "JetBrains Mono Variable", "SFMono-Regular", Consolas, "Liberation Mono", Menlo, monospace; font-size: 12px; }
        code { padding: 1px 5px; border-radius: 4px; background: var(--bg-shade); color: var(--label-base); }
        .muted { color: var(--label-muted); }
        .faint { color: var(--label-faint); }
        .subtitle { margin-bottom: 24px; color: var(--label-muted); }
        header .home:hover { color: var(--label-title); }
        header .refresh { margin-left: auto; align-self: center; }
        .chip {display: inline-flex; align-items: center; height: 20px; padding: 0 7px; border: 1px solid var(--border); border-radius: 999px; color: var(--label-muted); font-size: 12px; font-weight: 500; }

        .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 8px; margin-bottom: 28px; }
        a.tool { display: flex; align-items: center; gap: 10px; padding: 10px 12px; background: var(--bg-elevated); border: 1px solid var(--border-elevated); border-radius: 8px; box-shadow: var(--shadow); color: inherit; }
        a.tool:hover { background: var(--bg-hover); text-decoration: none; }
        .tool strong { display: block; color: var(--label-title); font-weight: 500; }
        .tool .description { display: block; overflow: hidden; color: var(--label-muted); font-size: 12px; text-overflow: ellipsis; white-space: nowrap; }
        .tool .text { flex: 1; min-width: 0; }
        .tool .chevron { width: 14px; height: 14px; flex: none; color: var(--label-faint); }
        .icon { display: inline-flex; width: 28px; height: 28px; flex: none; align-items: center; justify-content: center; border-radius: 6px; background: var(--bg-shade); }
        .icon svg { width: 16px; height: 16px; }
        .icon.red { color: var(--red); } .icon.blue { color: var(--blue); } .icon.purple { color: var(--purple); } .icon.gray { color: var(--label-muted); }

        .section { margin-bottom: 12px; background: var(--bg-elevated); border: 1px solid var(--border-elevated); border-radius: 10px; box-shadow: var(--shadow); }
        .section > .head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 4px 12px; padding: 12px 16px; }
        .section > .head p { flex-basis: 100%; color: var(--label-muted); font-size: 12px; }
        .section > .body { padding: 0 16px 14px; }
        .section > .head + .list, .section > .head + table { border-top: 1px solid var(--border-faint); }

        .list { list-style: none; margin: 0; padding: 0; }
        .list > li { display: flex; flex-wrap: wrap; align-items: baseline; gap: 2px 10px; min-height: 36px; padding: 8px 16px; border-bottom: 1px solid var(--border-faint); }
        .list > li:last-child { border-bottom: 0; }
        .list .name { color: var(--label-title); font-weight: 500; }
        .list .grow { flex: 1; min-width: 0; }
        .list .more { flex-basis: 100%; padding-left: 16px; color: var(--label-muted); font-size: 12px; }
        .list .more + .more { margin-top: 2px; }

        .status { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 500; white-space: nowrap; }
        .dot { width: 8px; height: 8px; flex: none; border-radius: 50%; background: var(--gray-dot); }
        .status.ok, .status.configured { color: var(--green); } .ok > .dot, .configured > .dot { background: var(--green-dot); }
        .status.warning { color: var(--yellow); } .warning > .dot { background: var(--yellow-dot); }
        .status.failed, .status.crashed { color: var(--red); } .failed > .dot, .crashed > .dot { background: var(--red-dot); }
        .status.skipped, .status.not-configured { color: var(--label-muted); }
        .counts { display: flex; flex-wrap: wrap; gap: 4px 14px; }

        .note { margin: 0 16px 12px; padding: 8px 12px; border: 1px solid var(--border-elevated); border-left-width: 3px; border-radius: 6px; background: var(--bg-base); color: var(--label-base); font-size: 12px; }
        .note.good { border-left-color: var(--green-dot); }
        .note.warn { border-left-color: var(--yellow-dot); }
        .note.bad { border-left-color: var(--red-dot); }

        .pill { display: inline-flex; align-items: center; height: 20px; padding: 0 8px; border-radius: 999px; background: var(--bg-shade); color: var(--label-base); font-size: 12px; font-weight: 500; white-space: nowrap; }
        .pill.configured { background: var(--green-soft); color: var(--green); }

        /* A two-column list of facts: the term above its value. */
        .facts { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px 24px; margin: 0; padding: 4px 16px 16px; }
        .facts dt { color: var(--label-muted); }
        .facts dd { margin: 2px 0 0; color: var(--label-title); overflow-wrap: anywhere; }

        /* A list of terms, each beside its value. */
        .terms { margin: 0; padding: 0 16px; }
        .terms > div { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 2fr); gap: 4px 24px; padding: 10px 0; border-top: 1px solid var(--border-faint); }
        .terms dt { color: var(--label-muted); }
        .terms dd { display: flex; flex-direction: column; align-items: flex-start; gap: 4px; margin: 0; min-width: 0; }
        .terms .hint { color: var(--label-muted); font-size: 12px; overflow-wrap: anywhere; }

        .empty { display: flex; flex-direction: column; align-items: center; gap: 6px; margin: 0 16px 16px; padding: 28px 16px; border: 1px dashed var(--border); border-radius: 8px; text-align: center; }
        .empty .icon { margin-bottom: 6px; color: var(--label-base); }
        .empty strong { color: var(--label-title); font-weight: 550; }
        .empty p { max-width: 440px; color: var(--label-muted); }
        .empty .button { margin-top: 10px; }
        a.button, a.button:hover { text-decoration: none; }

        .button { display: inline-flex; align-items: center; gap: 6px; height: 28px; padding: 0 12px; border: 1px solid var(--border-elevated); border-radius: 6px; background: var(--bg-elevated); box-shadow: var(--shadow); color: var(--label-title); font: inherit; font-size: 12px; font-weight: 500; cursor: pointer; }
        .button:hover { background: var(--bg-hover); }
        .button.primary { border-color: transparent; background: var(--primary); color: var(--primary-label); }
        .button.primary:hover { background: var(--primary-hover); }
        .button:disabled { opacity: .5; cursor: not-allowed; }
        .button svg { width: 14px; height: 14px; }
        .row { display: flex; gap: 8px; }
        .input { flex: 1; min-width: 0; height: 28px; padding: 0 10px; border: 1px solid var(--border); border-radius: 6px; background: var(--bg-base); color: var(--label-title); font: inherit; }
        .meta { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-bottom: 10px; }
        .result { margin-top: 10px; color: var(--label-muted); font-size: 12px; }
        .events { list-style: none; margin: 10px 0 0; padding: 0; font-size: 12px; }
        .events li { padding: 6px 0; border-top: 1px solid var(--border-faint); }

        @media (max-width: 640px) {
            body { padding: 0; }
            main { padding: 20px 16px 32px; border: 0; border-radius: 0; }
            .facts, .terms > div { grid-template-columns: minmax(0, 1fr); }
        }
    </style>
</head>
<body>
<main>
    <header>
        <h1>{{ __('devops::console.title') }}</h1>
        <a class="home muted" href="{{ url('/') }}" data-home>{{ $application->name }}</a>
        <span class="chip">{{ $application->environment }}</span>
        <a class="button refresh" href="{{ url()->current() }}">
            <svg viewBox="0 0 16 16" aria-hidden="true">{!! $refreshIcon !!}</svg>
            {{ __('devops::console.refresh') }}
        </a>
    </header>
    <p class="subtitle">{{ __('devops::console.subtitle') }}</p>

    @if ($tools !== [])
        <div class="grid">
            @foreach ($tools as $tool)
                @php($icon = $icons[$tool->key] ?? $icons['default'])
                <a class="tool" href="{{ $tool->url }}" data-tool="{{ $tool->key }}">
                    <span class="icon {{ $icon['color'] }}"><svg viewBox="0 0 16 16" aria-hidden="true">{!! $icon['body'] !!}</svg></span>
                    <span class="text">
                        <strong>{{ $tool->label }}</strong>
                        <span class="description">{{ $tool->description }}</span>
                    </span>
                    <svg class="chevron" viewBox="0 0 16 16" aria-hidden="true">{!! $chevronIcon !!}</svg>
                </a>
            @endforeach
        </div>
    @endif

    <section class="section" id="health">
        <div class="head">
            <h2>{{ __('devops::console.health.title') }}</h2>
            @if ($health->hasResults())
                <span class="counts">
                    @foreach ($statuses as $status)
                        @if ($health->count($status) > 0)
                            <span class="status {{ $status }}"><span class="dot"></span>{{ $health->count($status) }} {{ __('devops::console.health.' . $status) }}</span>
                        @endif
                    @endforeach
                </span>
                <p>
                    {{ __('devops::console.health.checked_at', ['time' => $health->checkedAt->format('Y-m-d H:i:s')]) }}
                    @if (\Illuminate\Support\Facades\Route::has('devops.health'))
                        · <a href="{{ route('devops.health') }}">{{ __('devops::console.health.view') }}</a>
                    @endif
                </p>
            @endif
        </div>
        @if (! $health->hasResults())
            <div class="empty" data-health="empty">
                <span class="icon"><svg viewBox="0 0 16 16" aria-hidden="true">{!! $activityIcon !!}</svg></span>
                <strong>{{ __('devops::console.health.empty_title') }}</strong>
                <p>{{ __('devops::console.health.empty_body') }}</p>
                <a class="button" href="{{ url()->current() }}">
                    <svg viewBox="0 0 16 16" aria-hidden="true">{!! $refreshIcon !!}</svg>
                    {{ __('devops::console.refresh') }}
                </a>
            </div>
        @else
            @if ($healthIsStale)
                <p class="note warn" data-health="stale">{{ __('devops::console.health.stale', ['time' => $health->checkedAt->format('Y-m-d H:i:s')]) }}</p>
            @endif
            @if ($checks !== [])
                @if ($needingAttention > 0)
                    <p class="note bad" data-health="attention">{{ trans_choice('devops::console.health.attention', $needingAttention, ['count' => $needingAttention]) }}</p>
                @else
                    <p class="note good" data-health="all-ok">{{ __('devops::console.health.all_ok') }}</p>
                @endif
                <ul class="list">
                    @foreach ($checks as $check)
                        <li data-check="{{ $check->name }}">
                            <span class="status {{ $check->status }}"><span class="dot"></span></span>
                            <span class="name grow">{{ $check->label }}</span>
                            @if ($check->summary)
                                <span class="muted mono">{{ $check->summary }}</span>
                            @endif
                            <span class="status {{ $check->status }}">{{ __('devops::console.health.' . $check->status) }}</span>
                            @if ($check->hint)
                                <span class="more">{{ $check->hint }}</span>
                            @endif
                            @if ($check->message)
                                <span class="more">{{ __('devops::console.health.detail') }} <span class="mono">{{ $check->message }}</span></span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        @endif
    </section>

    @if ($integrations !== [])
        <section class="section" id="integrations">
            <div class="head">
                <h2>{{ __('devops::console.integrations.title') }}</h2>
                <p>{{ __('devops::console.integrations.description') }}</p>
            </div>
            <dl class="terms">
                @foreach ($integrations as $integration)
                    <div data-integration="{{ $integration->key }}" data-configured="{{ $integration->configured ? 'true' : 'false' }}">
                        <dt>{{ $integration->label }}</dt>
                        <dd>
                            <span class="pill {{ $integration->configured ? 'configured' : '' }}">{{ __('devops::console.integrations.' . ($integration->configured ? 'configured' : 'not_configured')) }}</span>
                            @if ($integration->hint)
                                <span class="hint">{{ $integration->hint }}</span>
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @endif

    <section class="section" id="application">
        <div class="head">
            <h2>{{ __('devops::console.application.title') }}</h2>
        </div>
        <dl class="facts">
            <div><dt>{{ __('devops::console.application.environment') }}</dt><dd>{{ $application->environment }}</dd></div>
            <div><dt>{{ __('devops::console.application.app_version') }}</dt><dd class="mono">{{ $application->appVersion ?? $none }}</dd></div>
            <div><dt>{{ __('devops::console.application.release_version') }}</dt><dd class="mono">{{ $application->version ?? $none }}</dd></div>
            <div><dt>{{ __('devops::console.application.php') }}</dt><dd class="mono">{{ $application->phpVersion }}</dd></div>
            <div><dt>{{ __('devops::console.application.laravel') }}</dt><dd class="mono">{{ $application->laravelVersion }}</dd></div>
            <div><dt>{{ __('devops::console.application.debug') }}</dt><dd>{{ $onOff($application->debug) }}</dd></div>
            <div><dt>{{ __('devops::console.application.maintenance') }}</dt><dd>{{ $onOff($application->maintenance) }}</dd></div>
            <div><dt>{{ __('devops::console.application.configuration_cached') }}</dt><dd>{{ $yesNo($application->configurationCached) }}</dd></div>
            <div><dt>{{ __('devops::console.application.routes_cached') }}</dt><dd>{{ $yesNo($application->routesCached) }}</dd></div>
            <div>
                <dt>{{ __('devops::console.application.repository') }}</dt>
                <dd class="mono">
                    @if ($application->githubUrl())
                        <a href="{{ $application->githubUrl() }}">{{ $application->githubRepository }}</a>
                    @else
                        {{ $none }}
                    @endif
                </dd>
            </div>
            <div>
                <dt>{{ __('devops::console.application.hosting') }}</dt>
                <dd>{{ __('devops::console.application.' . ($application->hosting->isLaravelCloud() ? 'laravel_cloud' : 'hosting_other')) }}</dd>
            </div>
            @if ($application->hosting->isLaravelCloud())
                <div><dt>{{ __('devops::console.application.cloud_environment') }}</dt><dd class="mono">{{ $application->hosting->environmentId ?? $none }}</dd></div>
            @endif
            <div><dt>{{ __('devops::console.application.commit') }}</dt><dd class="mono">{{ $application->hosting->commitSha ?? $none }}</dd></div>
            <div>
                <dt>{{ trans_choice('devops::console.application.sentry', max(count($application->sentryProjectIds), 1)) }}</dt>
                <dd class="mono">{{ $application->sentryProjectIds !== [] ? implode(', ', $application->sentryProjectIds) : $none }}</dd>
            </div>
        </dl>
    </section>

    @if ($sentryTestEnabled)
        <section class="section" id="sentry-test">
            <div class="head">
                <h2>{{ __('devops::console.sentry.title') }}</h2>
                <p>{{ __('devops::console.sentry.description') }}</p>
            </div>
            @if ($sentryOutcome === \Witify\Devops\ValueObjects\SentryTestResultData::SENT)
                <p class="note good" data-sentry-outcome="sent">
                    {{ __('devops::console.sentry.sent') }}
                    @if ($sentryEventId)
                        — {{ __('devops::console.sentry.event_id', ['id' => $sentryEventId]) }}
                    @endif
                </p>
            @elseif (in_array($sentryOutcome, \Witify\Devops\ValueObjects\SentryTestResultData::OUTCOMES, true))
                <p class="note {{ $sentryOutcome === \Witify\Devops\ValueObjects\SentryTestResultData::DROPPED ? 'warn' : 'bad' }}" data-sentry-outcome="{{ $sentryOutcome }}">{{ __('devops::console.sentry.' . $sentryOutcome) }}</p>
            @endif
            <div class="body">
                <form method="POST" action="{{ route('devops.console.sentry_test') }}">
                    @csrf
                    <button class="button" type="submit">
                        <svg viewBox="0 0 16 16" aria-hidden="true">{!! $serverIcon !!}</svg>
                        {{ __('devops::console.sentry.button') }}
                    </button>
                </form>
            </div>
        </section>
    @endif

    @if ($echo !== null)
        <section class="section" id="echo-test" data-echo="{{ json_encode($echoClient) }}" data-labels="{{ json_encode($echoLabels) }}">
            <div class="head">
                <h2>{{ __('devops::console.echo.title') }}</h2>
                <p>{{ __('devops::console.echo.description') }}</p>
            </div>
            <div class="body">
                <p class="meta">
                    <span class="status" id="echo-status"><span class="dot"></span><span id="echo-status-text">{{ __('devops::console.echo.socket', ['state' => __('devops::console.echo.disconnected')]) }}</span></span>
                    <code>private-{{ $echo->channel }}</code>
                </p>
                <form class="row" id="echo-form">
                    <input class="input" name="message" type="text" maxlength="255" value="{{ \Witify\Devops\Http\Controllers\EchoTestController::DEFAULT_MESSAGE }}">
                    <button class="button primary" type="submit">
                        <svg viewBox="0 0 16 16" aria-hidden="true">{!! $broadcastIcon !!}</svg>
                        {{ __('devops::console.echo.button') }}
                    </button>
                </form>
                <p class="result" id="echo-result" hidden></p>
                <ul class="events" id="echo-events"></ul>
            </div>
        </section>
        <script src="https://cdn.jsdelivr.net/npm/pusher-js@8/dist/web/pusher.min.js"></script>
        <script src="https://cdn.jsdelivr.net/npm/laravel-echo@2/dist/echo.iife.js"></script>
        <script>
            (function () {
                var card = document.getElementById('echo-test');
                var config = JSON.parse(card.dataset.echo);
                var labels = JSON.parse(card.dataset.labels);
                var status = document.getElementById('echo-status');
                var statusText = document.getElementById('echo-status-text');
                var events = document.getElementById('echo-events');
                var result = document.getElementById('echo-result');
                var form = document.getElementById('echo-form');

                // The browser build of laravel-echo 2 exposes a module namespace: the class is its default export.
                var EchoClient = window.Echo && window.Echo.default ? window.Echo.default : window.Echo;

                var echo = new EchoClient({
                    broadcaster: config.broadcaster,
                    key: config.key,
                    cluster: config.cluster || undefined,
                    wsHost: config.host || undefined,
                    wsPort: config.port || undefined,
                    wssPort: config.port || undefined,
                    forceTLS: config.force_tls,
                    enabledTransports: ['ws', 'wss'],
                    authEndpoint: config.auth_endpoint,
                    csrfToken: config.csrf_token
                });

                function setState(state) {
                    var known = state === 'connected' ? 'connected' : (state === 'connecting' || state === 'initialized' ? 'connecting' : 'disconnected');
                    statusText.textContent = labels.socket.replace(':state', labels[known]);
                    status.className = 'status ' + (known === 'connected' ? 'ok' : (known === 'connecting' ? 'warning' : 'failed'));
                }

                var connection = echo.connector.pusher.connection;
                setState(connection.state);
                connection.bind('state_change', function (states) { setState(states.current); });

                echo.private(config.channel).listen('.' + config.event, function (payload) {
                    var item = document.createElement('li');
                    item.textContent = labels.received + ' ' + new Date().toLocaleTimeString() + ' — ' + payload.message;
                    events.insertBefore(item, events.firstChild);
                });

                form.addEventListener('submit', function (event) {
                    event.preventDefault();
                    result.hidden = true;

                    fetch(config.send_url, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': config.csrf_token,
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: JSON.stringify({ message: form.elements.message.value })
                    }).then(function (response) {
                        if (!response.ok) { throw response.status; }
                        return response.json();
                    }).then(function (data) {
                        result.textContent = labels.sent.replace(':channel', data.channel);
                        result.hidden = false;
                    }).catch(function (failure) {
                        result.textContent = labels.error.replace(':status', failure);
                        result.hidden = false;
                    });
                });
            })();
        </script>
    @endif
</main>
</body>
</html>
