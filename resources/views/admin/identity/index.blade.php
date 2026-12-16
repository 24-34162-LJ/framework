{{--
    FILE PURPOSE
    File   : resources/views/admin/identity/index.blade.php
    Feature: ID Recognition
    Purpose: Admin list of client ID checks (review queue).
--}}

<x-app-layout title="{{ __('ID Verification') }}" active="identity" :breadcrumbs="[['Dashboard', '/account-management/admin.php'], ['ID Verification', null]]">
    @push('styles')
        <link href="{{ asset('assets/css/staff.css') }}?v=11" rel="stylesheet">
        <link href="{{ asset('assets/css/shipments.css') }}?v=11" rel="stylesheet">
        <link href="{{ asset('assets/css/reports.css') }}?v=21" rel="stylesheet">
        <link href="{{ asset('assets/css/queue_tiles.css') }}?v=2" rel="stylesheet">
        <link href="{{ asset('assets/css/identity.css') }}?v=16" rel="stylesheet">
    @endpush

    @php
        $tabs = ['needs_review' => 'Needs review', 'verified' => 'Verified', 'rejected' => 'Rejected', 'all' => 'All'];
        $badges = ['verified' => 'badge-green', 'needs_review' => 'badge-amber', 'rejected' => 'badge-red', 'processing' => 'badge-blue'];
        $emptyText = [
            'needs_review' => [
                'Nothing to review',
                'Every uploaded ID has been decided. New IDs that need a manual check will appear here.',
            ],
            'verified' => ['No verified IDs yet', 'IDs approved automatically or by an admin will appear here.'],
            'rejected' => ['No rejected IDs', 'IDs that were not accepted will appear here.'],
            'all' => ['No IDs uploaded yet', 'Clients upload their ID from the ID verification section of My Profile.'],
        ][$status];
    @endphp

    <div class="page idv-page idv-scope">
        <header class="page-head qt-head">
            <div>
                <h1>{{ __('ID Verification') }}</h1>
                <p class="sub">{{ __('Check client IDs that could not be verified automatically.') }}</p>
            </div>
            <p class="qt-all">
                @if ($status === 'all')
                    <a href="{{ route('admin.identity.index', ['status' => 'all']) }}" aria-current="page" class="is-active">{{ __('Showing all IDs') }}</a>
                @else
                    <a class="btn" href="{{ route('admin.identity.index', ['status' => 'all']) }}">{{ __('View all IDs') }}</a>
                @endif
            </p>
        </header>

        @if (session('success'))
            <div class="flash" role="status">{{ session('success') }}</div>
        @endif

        @php
            $tiles = [
                'needs_review' => ['Needs review', 'Waiting for your decision', 'warn', 'warn'],
                'verified' => ['Verified', 'Approved automatically or by an admin', 'ok', 'pass'],
                'rejected' => ['Rejected', 'Not accepted', 'bad', 'fail'],
            ];
            $emptyIcon = ['needs_review' => 'pass', 'verified' => 'shield', 'rejected' => 'idcard', 'all' => 'idcard'][$status];
        @endphp

        <nav class="qt-tiles" aria-label="{{ __('Filter ID checks by status') }}">
            @foreach ($tiles as $key => [$label, $note, $tone, $icon])
                @php
                    $count = (int) ($counts[$key] ?? 0);
                @endphp
                <a class="qt-tile qt-tile--{{ $tone }} {{ $status === $key ? 'is-active' : '' }} {{ $key === 'needs_review' && $count > 0 ? 'has-work' : '' }}"
                    href="{{ route('admin.identity.index', ['status' => $key]) }}" @if ($status === $key) aria-current="page" @endif>
                    <span class="qt-tile__head"><span class="qt-tile__icon">@include('partials.identity-icon', ['name' => $icon])</span>{{ __((string) ($label)) }}</span>
                    <strong class="qt-tile__count">{{ number_format($count) }}</strong>
                    <span class="qt-tile__note">{{ $note }}</span>
                </a>
            @endforeach
        </nav>

        <section class="fcard report-records idv-queue qt-queue" aria-labelledby="idv-queue-heading">
            <header class="qt-queue__head @if ($verifications->isEmpty()) idv-sr @endif">
                <h2 id="idv-queue-heading">{{ $tabs[$status] === 'All' ? __('All IDs') : $tabs[$status] }}</h2>
                <span class="qt-queue__count">{{ number_format($verifications->total()) }} {{ $verifications->total() === 1 ? __('ID') : __('IDs') }}</span>
            </header>

            @if ($verifications->isEmpty())
                <div class="qt-empty" role="status"><span class="qt-empty__icon">@include('partials.identity-icon', ['name' => $emptyIcon])</span><strong>{{ $emptyText[0] }}</strong><span>{{ $emptyText[1] }}</span></div>
            @else
                <div class="report-table-wrap">
                    <table class="report-table">
                        <caption class="idv-sr">{{ __('Client ID checks') }}, {{ strtolower($tabs[$status]) }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ __('Client') }}</th>
                                <th scope="col">{{ __('ID type') }}</th>
                                <th scope="col">{{ __('Status') }}</th>
                                <th scope="col">{{ __('Reason') }}</th>
                                <th scope="col">{{ __('Uploaded') }}</th>
                                <th scope="col"><span class="idv-sr">{{ __('Action') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($verifications as $item)
                                @php
                                    $reason = match (true) {
                                        $item->status === 'processing' => $item->isStaleProcessing()
                                            ? 'Not read yet: the background reader has not run. Check that the queue worker is running, or review the image yourself.'
                                            : 'Being read now.',
                                        (bool) $item->reader_error => 'Automatic reading failed. Check the image yourself.',
                                        default => implode(' ', $item->checks['reasons'] ?? []),
                                    };
                                @endphp
                                <tr>
                                    <td class="idv-client-cell">
                                        <strong>{{ $item->client?->client_name ?? __('No company') }}</strong><span>{{ $item->user?->full_name ?? __('Unknown user') }}</span>
                                    </td>
                                    <td>{{ \App\Services\Identity\PhIdRules::label($item->id_type) }}</td>
                                    <td><span class="badge {{ $badges[$item->status] ?? 'badge-blue' }}">{{ __((string) ($item->statusLabel())) }}</span>
                                    </td>
                                    <td class="idv-reason">{{ $reason !== '' ? \Illuminate\Support\Str::limit($reason, 120) : '—' }}</td>
                                    <td>{{ $item->created_at?->translatedFormat('M d, Y · g:i A') }}</td>
                                    <td><a href="{{ route('admin.identity.show', $item->verification_id) }}"
                                            aria-label="Review ID #{{ $item->verification_id }} from {{ $item->client?->client_name ?? $item->user?->full_name }}">{{ $item->status === 'needs_review' ? __('Review') : __('View') }}</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($verifications->hasPages())
                    <footer class="report-pager">
                        <span>{{ __('Showing') }} {{ $verifications->firstItem() }}–{{ $verifications->lastItem() }} {{ __('of') }}
                            {{ number_format($verifications->total()) }}</span>
                        <nav aria-label="{{ __('ID check pages') }}">
                            @if ($verifications->currentPage() > 1)
                                <a href="{{ $verifications->previousPageUrl() }}">{{ __('Previous') }}</a>
                            @endif
                            <span>{{ __('Page') }} {{ $verifications->currentPage() }} {{ __('of') }} {{ $verifications->lastPage() }}</span>
                            @if ($verifications->hasMorePages())
                                <a href="{{ $verifications->nextPageUrl() }}">{{ __('Next') }}</a>
                            @endif
                        </nav>
                    </footer>
                @endif
            @endif
        </section>
    </div>
</x-app-layout>
