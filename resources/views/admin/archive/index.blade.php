{{--
    FILE PURPOSE
    File   : resources/views/admin/archive/index.blade.php
    Feature: Admin - Archive
    Purpose: Lists archived shipments, user accounts and documents (nothing is permanently deleted)
             with a Restore button for each.
--}}

@php
    $tabUrl = fn (string $key): string => route('admin.archive', array_filter(['tab' => $key, 'q' => $search !== '' ? $search : null]));
    $by = fn ($item): string => $archivedBy[$item->archived_by] ?? '—';
    $when = fn ($item): string => \Illuminate\Support\Carbon::parse($item->archived_at)->translatedFormat('M d, Y · g:i A');
@endphp

<x-app-layout title="{{ __('Archive') }}" active="archive" :breadcrumbs="[['Dashboard', route('admin.dashboard')], ['Archive', null]]">
    @push('styles')
        <link href="{{ asset('assets/css/staff.css') }}?v=11" rel="stylesheet">
        <link href="{{ asset('assets/css/shipments.css') }}?v=12" rel="stylesheet">
        <link href="{{ asset('assets/css/reports.css') }}?v=21" rel="stylesheet">
        <link href="{{ asset('assets/css/activity.css') }}?v=10" rel="stylesheet">
    @endpush
    <div class="page report-page activity-page">
        <header class="page-head">
            <div>
                <h1>{{ __('Archive') }}</h1>
                <p>{{ __('Removed records are kept here, never deleted. Restore any of them at any time.') }}</p>
            </div>
        </header>

        @if (session('success'))
            <div class="alert alert-success" role="status">{{ session('success') }}</div>
        @endif

        <nav class="report-tabs activity-tabs" aria-label="{{ __('Archive lists') }}">
            @foreach ($tabs as $key => $label)
                <a class="{{ $tab === $key ? 'active' : '' }}" href="{{ $tabUrl($key) }}"
                    @if ($tab === $key) aria-current="page" @endif>{{ __((string) ($label)) }} <span
                        class="activity-tab-count">{{ number_format($counts[$key]) }}</span></a>
            @endforeach
        </nav>

        <section class="fcard report-records">
            <header>
                <div>
                    <h2>{{ __('Archived') }} {{ mb_strtolower($tabs[$tab]) }}</h2>
                    <p>{{ number_format($items->total()) }} {{ $search !== '' ? 'matching' : 'archived' }} {{ $items->total() === 1 ? 'record' : 'records' }}.</p>
                </div>
            </header>
            <form class="activity-search" method="get" action="{{ route('admin.archive') }}" role="search">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <label for="archive-search-input">{{ __('Search archived') }} {{ mb_strtolower($tabs[$tab]) }}</label>
                <div class="activity-search-controls">
                    <input data-suggest="{{ $tab === 'users' ? 'archived-user' : ($tab === 'documents' ? 'shipment,archived-shipment' : 'archived-shipment') }}" id="archive-search-input" type="search" name="q" value="{{ $search }}"
                        placeholder="{{ $tab === 'users' ? __('Name or email') : ($tab === 'documents' ? __('Shipment, document type or file name') : __('Shipment reference')) }}">
                    <button class="btn btn-primary" type="submit">{{ __('Search') }}</button>
                    @if ($search !== '')
                        <a class="btn btn-secondary" href="{{ route('admin.archive', ['tab' => $tab]) }}">{{ __('Clear') }}</a>
                    @endif
                </div>
            </form>
            <div class="report-table-wrap">
                <table class="report-table activity-table">
                    <thead>
                        <tr>
                            @if ($tab === 'users')
                                <th>{{ __('Name') }}</th><th>{{ __('Email') }}</th><th>{{ __('Role') }}</th>
                            @elseif ($tab === 'documents')
                                <th>{{ __('Shipment') }}</th><th>{{ __('Document') }}</th><th>{{ __('File') }}</th>
                            @else
                                <th>{{ __('Reference') }}</th><th>{{ __('Client') }}</th><th>{{ __('Status') }}</th>
                            @endif
                            <th>{{ __('Reason') }}</th><th>{{ __('Archived') }}</th><th>{{ __('Archived By') }}</th><th><span class="sr-only">{{ __('Action') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($items as $item)
                            <tr>
                                @if ($tab === 'users')
                                    <td>{{ $item->full_name }}</td><td>{{ $item->email }}</td><td>{{ ucfirst($item->role) }}</td>
                                @elseif ($tab === 'documents')
                                    <td>{{ $item->shipment?->reference_no ?? '—' }}</td><td>{{ __((string) ($item->doc_type)) }}</td><td>{{ $item->original_name ?: basename((string) $item->file_path) }}</td>
                                @else
                                    <td><a href="{{ route('shipments.show', $item->shipment_id) }}">{{ $item->reference_no }}</a></td>
                                    <td>{{ $item->client?->client_name ?? '—' }}</td><td>{{ __((string) ($item->current_status)) }}</td>
                                @endif
                                <td>{{ $item->archive_reason ?: '—' }}</td>
                                <td>{{ $when($item) }}</td>
                                <td>{{ $by($item) }}</td>
                                <td>
                                    @php $id = $tab === 'users' ? $item->user_id : ($tab === 'documents' ? $item->document_id : $item->shipment_id); @endphp
                                    <form method="post" action="{{ route('admin.archive.restore', [$tab, $id]) }}"
                                        onsubmit="return confirm('Restore this record?');">
                                        @csrf
                                        <button class="btn btn-secondary" type="submit">{{ __('Restore') }}</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="report-empty">{{ $search !== '' ? __('Nothing in the archive matches your search.') : __('Nothing archived here.') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $items->links() }}
        </section>
    </div>
</x-app-layout>
