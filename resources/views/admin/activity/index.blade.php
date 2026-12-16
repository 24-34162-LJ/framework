{{--
    FILE PURPOSE
    File   : resources/views/admin/activity/index.blade.php
    Feature: Admin - Activity log
    Purpose: Admin "Activity" page: "All activity" and "Shipment updates" tabs, each searchable and paged.
--}}

@php
    $isShipments = $tab === \App\Http\Controllers\Admin\ActivityController::TAB_SHIPMENTS;
    $tabs = [
        'all' => ['All activity', 'Everything people did: sign-ins, accounts, documents, billing and status changes.'],
        'shipments' => ['Shipment updates', 'The shipment status timeline: stage, update, remarks and who made it.'],
    ];
    // Switching tabs keeps the search; paging restarts on the new tab.
    $tabUrl = fn(string $key): string => route(
        'admin.activity',
        array_filter(['tab' => $key === 'all' ? null : $key, 'q' => $search !== '' ? $search : null]),
    );
    $noun = $isShipments ? ['update', 'updates'] : ['event', 'events'];
@endphp

<x-app-layout title="{{ __('Activity') }}" active="activity" :breadcrumbs="[['Dashboard', route('admin.dashboard')], ['Activity', null]]">
    @push('styles')
        <link href="{{ asset('assets/css/staff.css') }}?v=11" rel="stylesheet">
        <link href="{{ asset('assets/css/shipments.css') }}?v=12" rel="stylesheet">
        <link href="{{ asset('assets/css/reports.css') }}?v=21" rel="stylesheet">
        <link href="{{ asset('assets/css/activity.css') }}?v=10" rel="stylesheet">
    @endpush
    <div class="page report-page activity-page">
        <header class="page-head">
            <div>
                <h1>{{ __('Activity') }}</h1>
            </div>
            <a class="btn btn-secondary" href="{{ route('admin.dashboard') }}">{{ __('Back to Dashboard') }}</a>
        </header>

        <nav class="report-tabs activity-tabs" aria-label="{{ __('Activity lists') }}">
            @foreach ($tabs as $key => [$label])
                <a class="{{ $tab === $key ? 'active' : '' }}" href="{{ $tabUrl($key) }}"
                    @if ($tab === $key) aria-current="page" @endif>{{ __((string) ($label)) }} <span
                        class="activity-tab-count">{{ number_format($counts[$key] ?? 0) }}</span></a>
            @endforeach
        </nav>

        <section class="fcard report-records">
            <header>
                <div>
                    <h2>{{ $tabs[$tab][0] }}</h2>
                    <p>{{ $tabs[$tab][1] }} {{ number_format($items->total()) }} {{ $search !== '' ? 'matching' : 'recorded' }}
                        {{ $items->total() === 1 ? $noun[0] : $noun[1] }}.</p>
                </div>
            </header>
            <form class="activity-search" method="get" action="{{ route('admin.activity') }}" role="search">
                @if ($isShipments)
                    <input type="hidden" name="tab" value="shipments">
                @endif
                <label for="activity-search-input">{{ __('Search') }} {{ mb_strtolower($tabs[$tab][0]) }}</label>
                <div class="activity-search-controls">
                    <input data-suggest="{{ $isShipments ? 'shipment' : 'user' }}" id="activity-search-input" type="search" name="q" value="{{ $search }}"
                        placeholder="{{ $isShipments ? __('Shipment, stage, update, staff, or remarks') : __('Client, staff, admin, action, or description') }}">
                    <button class="btn btn-primary" type="submit">{{ __('Search') }}</button>
                    @if ($search !== '')
                        <a class="btn btn-secondary"
                            href="{{ route('admin.activity', $isShipments ? ['tab' => 'shipments'] : []) }}">{{ __('Clear') }}</a>
                    @endif
                </div>
            </form>
            <div class="report-table-wrap">
                <table class="report-table activity-table {{ $isShipments ? 'activity-table-shipments' : '' }}">
                    @if ($isShipments)
                        <thead>
                            <tr>
                                <th>{{ __('Date & Time') }}</th>
                                <th>{{ __('Shipment') }}</th>
                                <th>{{ __('Stage') }}</th>
                                <th>{{ __('Update') }}</th>
                                <th>{{ __('Remarks') }}</th>
                                <th>{{ __('Updated By') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($items as $item)
                                <tr>
                                    <td>{{ $item->updated_at?->translatedFormat('M d, Y · g:i A') ?? '—' }}</td>
                                    <td>
                                        @if ($item->shipment)
                                            <a
                                            href="{{ route('shipments.show', $item->shipment->shipment_id) }}">{{ $item->shipment->reference_no }}</a>@else—
                                        @endif
                                    </td>
                                    <td>{{ __((string) ($item->stage)) }}</td>
                                    <td>{{ $item->status }}</td>
                                    <td>{{ $item->remarks ?: '—' }}</td>
                                    <td>{{ $item->updatedBy?->full_name ?: __('System') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="report-empty">
                                        {{ $search !== '' ? __('No shipment updates match your search.') : __('No shipment updates recorded yet.') }}
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    @else
                        <thead>
                            <tr>
                                <th>{{ __('Date & Time') }}</th>
                                <th>{{ __('Activity Type') }}</th>
                                <th>{{ __('Description') }}</th>
                                <th>{{ __('Performed By') }}</th>
                                <th>{{ __('Role') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($items as $item)
                                <tr>
                                    <td>{{ $item->created_at?->translatedFormat('M d, Y · g:i A') ?? '—' }}</td>
                                    <td><span class="activity-type">{{ __((string) ($item->activity_type)) }}</span></td>
                                    <td>{{ $item->description }}</td>
                                    <td>{{ $item->performed_by_name ?: __('System') }}</td>
                                    <td>{{ $item->performed_by_role ? ucfirst($item->performed_by_role) : '—' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="report-empty">
                                        {{ $search !== '' ? __('No activity matches your search.') : __('No activity recorded yet.') }}</td>
                                </tr>
                            @endforelse
                        </tbody>
                    @endif
                </table>
            </div>
            <footer class="report-pager"><span>{{ __('Showing') }} {{ $items->firstItem() ?? 0 }}–{{ $items->lastItem() ?? 0 }} {{ __('of') }}
                    {{ number_format($items->total()) }}</span>
                <nav aria-label="{{ $tabs[$tab][0] }} pages">
                    @if ($items->currentPage() > 1)
                        <a href="{{ $items->url(1) }}" aria-label="{{ __('First page') }}">{{ __('First') }}</a><a
                            href="{{ $items->previousPageUrl() }}">{{ __('Previous') }}</a>
                    @endif
                    <span>
                        {{ __('Page') }} {{ $items->currentPage() }} {{ __('of') }} {{ $items->lastPage() }}</span>
                    @if ($items->hasMorePages())
                        <a href="{{ $items->nextPageUrl() }}">{{ __('Next') }}</a><a href="{{ $items->url($items->lastPage()) }}"
                            aria-label="{{ __('Last page') }}">{{ __('Last') }}</a>
                    @endif
                </nav>
            </footer>
        </section>
    </div>
</x-app-layout>
