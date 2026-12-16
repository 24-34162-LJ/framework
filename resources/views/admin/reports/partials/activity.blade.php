{{--
    FILE PURPOSE
    File   : resources/views/admin/reports/partials/activity.blade.php
    Feature: Reports - Activity
    Purpose: Audit view of the activity log: work vs sign-ins, sensitive actions, active users,
             after-hours work, actions per day, by hour and weekday, per user, unusual jumps in
             sensitive actions, and the sensitive-actions log. Figures come from App\Services\ActivityAnalytics.
--}}

@php
    $a = $activityAnalytics;
    $k = $a['kpis'];
    $pk = $k['prev'];
    $p = $a['period'];
    $fmtDate = fn ($d) => \Illuminate\Support\Carbon::parse($d)->translatedFormat('M j, Y');
    $when = fn ($d) => \Illuminate\Support\Carbon::parse($d)->translatedFormat('M j, g:i A');
    $delta = function ($now, $before, bool $lowerIsBetter = false) {
        if ($before <= 0) {
            return $now > 0 ? ['New this period', $lowerIsBetter ? 'down' : 'up'] : null;
        }
        $pct = ($now - $before) / $before * 100;
        $good = $lowerIsBetter ? $pct <= 0 : $pct >= 0;
        return [($pct >= 0 ? '▲ ' : '▼ ') . number_format(abs($pct), 1) . '% vs previous', $good ? 'up' : 'down'];
    };
    $hoursText = \Illuminate\Support\Carbon::today()->setTime(\App\Services\ActivityAnalytics::OFFICE_START, 0)->format('ga') . '–' . \Illuminate\Support\Carbon::today()->setTime(\App\Services\ActivityAnalytics::OFFICE_END, 0)->format('ga');
    $cards = [
        ['Actions', $k['work'], $pk['work'], 'Work done, sign-ins left out', false, false],
        ['Sensitive actions', $k['sensitive'], $pk['sensitive'], 'Payments, corrections, approvals, archiving, access', true, $k['sensitive'] > 0],
        ['Active users', $k['users'], $pk['users'], 'People who did work in the period', false, false],
        ['After-hours actions', $k['after_hours'], $pk['after_hours'], 'Outside ' . $hoursText . ' or on weekends', true, $k['after_hours'] > 0],
        ['Sign-ins', $k['signins'], $pk['signins'], 'Logins in the period', false, false],
        ['Unusual activity', $k['unusual'], null, 'Users whose sensitive actions more than doubled', true, $k['unusual'] > 0],
    ];
    $sensitive = array_slice($a['sensitive_list'], 0, 15);
@endphp

<p class="bi-period">
    {{ __('Period') }} {{ $fmtDate($p['from']) }} – {{ $fmtDate($p['to']) }}, {{ __('compared with') }} {{ $fmtDate($p['prev_from']) }} – {{ $fmtDate($p['prev_to']) }}.
    {{ number_format($k['total']) }} {{ __('records in all, of which') }} {{ number_format($k['total'] - $k['work']) }} {{ __('are sign-ins and sign-outs. Office hours are') }} {{ $hoursText }}, {{ __('Monday to Friday.') }}
</p>

<section class="bi-kpis" aria-label="{{ __('Key figures') }}">
    @foreach ($cards as [$label, $now, $before, $note, $lowerIsBetter, $alert])
        @php($d = $before === null ? null : $delta($now, $before, $lowerIsBetter))
        <article class="fcard bi-kpi {{ $alert ? 'bi-kpi-alert' : '' }}">
            <span>{{ __((string) ($label)) }}</span>
            <strong>{{ number_format($now) }}</strong>
            <small>{{ $note }}</small>
            @if ($d)<em class="bi-delta {{ $d[1] }}">{{ $d[0] }}</em>@endif
        </article>
    @endforeach
</section>

<div class="bi-grid bi-grid-wide">
    <section class="fcard report-chart bi-fill">
        <header><h2>{{ __('Actions per day') }}</h2><p class="bi-sub">{{ __('Everyday work, sensitive actions and sign-ins') }}</p></header>
        <div class="report-canvas-wrap"><canvas role="img" id="act-daily" aria-label="{{ __('Actions per day by kind') }}"></canvas></div>
    </section>
    <section class="fcard">
        <header><h2>{{ __('Actions by type') }}</h2><p class="bi-sub">{{ __('Sign-ins left out') }}</p></header>
        @if (!$a['by_type'])
            <p class="report-empty">{{ __('No actions in this period.') }}</p>
        @else
            <table class="bi-table">
                <thead><tr><th>{{ __('Type') }}</th><th class="num">{{ __('Actions') }}</th><th class="num">{{ __('Share') }}</th></tr></thead>
                <tbody>
                    @foreach ($a['by_type'] as $type => $n)
                        <tr><td>{{ __((string) ($type)) }}</td><td class="num">{{ number_format($n) }}</td><td class="num">{{ number_format($n / max(1, $k['work']) * 100, 1) }}%</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
</div>

<section class="fcard bi-block">
    <header><h2>{{ __('By user') }}</h2><p class="bi-sub">{{ __('Most active first · sensitive actions compared with the previous period') }}</p></header>
    @if (!$a['users'])
        <p class="report-empty">{{ __('No activity in this period.') }}</p>
    @else
        <div class="bi-scroll">
            <table class="bi-table">
                <thead><tr><th>{{ __('User') }}</th><th>{{ __('Role') }}</th><th class="num">{{ __('Actions') }}</th><th class="num">{{ __('Sensitive') }}</th><th class="num">{{ __('Previous') }}</th><th class="num">{{ __('After hours') }}</th><th class="num">{{ __('Sign-ins') }}</th><th class="num">{{ __('Last seen') }}</th></tr></thead>
                <tbody>
                    @foreach ($a['users'] as $u)
                        @php($jump = $u['sensitive'] >= 5 && $u['sensitive'] > 2 * $u['sensitive_prev'])
                        <tr class="{{ $jump ? 'bi-risk' : '' }}">
                            <td>{{ $u['user'] }}@if ($jump)<span class="bi-tag" title="{{ __('Sensitive actions more than doubled vs the previous period') }}">{{ __('unusual') }}</span>@endif</td>
                            <td>{{ ucfirst($u['role']) }}</td>
                            <td class="num">{{ number_format($u['actions']) }}</td>
                            <td class="num {{ $u['sensitive'] ? 'bi-risk-text' : '' }}">{{ number_format($u['sensitive']) }}</td>
                            <td class="num">{{ number_format($u['sensitive_prev']) }}</td>
                            <td class="num">{{ number_format($u['after_hours']) }}</td>
                            <td class="num">{{ number_format($u['signins']) }}</td>
                            <td class="num">{{ $when($u['last_seen']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>

<div class="bi-grid bi-grid-half">
    <section class="fcard report-chart">
        <header><h2>{{ __('By hour of day') }}</h2><p class="bi-sub">{{ __('Orange is outside office hours') }}</p></header>
        <div class="report-canvas-wrap"><canvas role="img" id="act-hours" aria-label="{{ __('Actions by hour of day') }}"></canvas></div>
    </section>
    <section class="fcard report-chart">
        <header><h2>{{ __('By weekday') }}</h2><p class="bi-sub">{{ __('Orange is the weekend') }}</p></header>
        <div class="report-canvas-wrap"><canvas role="img" id="act-weekdays" aria-label="{{ __('Actions by weekday') }}"></canvas></div>
    </section>
</div>

<section class="fcard bi-block">
    <header>
        <h2>{{ __('Sensitive actions') }}</h2>
        <p class="bi-sub">{{ __('Newest first') }} · {{ number_format(count($a['sensitive_list'])) }} {{ __('in the period, latest') }} {{ count($sensitive) }} {{ __('shown (all in Export summary)') }}</p>
    </header>
    @if (!$sensitive)
        <p class="report-empty">{{ __('No sensitive actions in this period.') }}</p>
    @else
        <div class="bi-scroll">
            <table class="bi-table">
                <thead><tr><th>{{ __('When') }}</th><th>{{ __('User') }}</th><th>{{ __('Type') }}</th><th>{{ __('What happened') }}</th></tr></thead>
                <tbody>
                    @foreach ($sensitive as $e)
                        <tr>
                            <td>{{ $when($e->created_at) }}@if ($e->after_hours)<span class="bi-tag" title="{{ __('Outside office hours') }}">{{ __('after hours') }}</span>@endif</td>
                            <td>{{ $e->actor }}</td>
                            <td>{{ __((string) ($e->activity_type)) }}</td>
                            <td>{{ $e->description }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
