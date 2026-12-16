{{--
    FILE PURPOSE
    File   : resources/views/admin/search/index.blade.php
    Feature: Admin - Search
    Purpose: Admin search results page.
--}}

<x-app-layout title="{{ __('Search') }}" active="search" :breadcrumbs="[['Dashboard', route('admin.dashboard')], ['Search', null]]">
    @push('styles')
        <link href="{{ asset('assets/css/staff.css') }}?v=11" rel="stylesheet">
        <link href="{{ asset('assets/css/shipments.css') }}?v=12" rel="stylesheet">
        <style>

            .record-search {
                max-width: 1100px;
                margin: 0 auto
            }

            .record-search h1 {
                margin: 0 0 8px;
                color: #1e2f4d
            }

            .record-search .muted {
                color: #677b9a
            }

            .record-search-form {
                display: flex;
                gap: 10px;
                margin: 22px 0
            }

            .record-search-form > .picker {
                flex: 1;
                min-width: 0;
                display: flex;
            }

            .record-search-form input {
                flex: 1;
                width: auto;
                max-width: none;
                min-width: 0;
                min-height: 44px;
                font-size: 16px;
                padding: 12px 14px;
                border: 1px solid #c1c9d5;
                border-radius: 8px;
                font: inherit
            }

            .record-search-form button {
                padding: 0 22px;
                border: 0;
                border-radius: 8px;
                background: #1e2f4d;
                color: #fff;
                font: inherit;
                cursor: pointer
            }

            .search-results {
                background: #fff;
                border: 1px solid #e2e6ec;
                border-radius: 14px;
                padding: 20px 22px;
                margin: 18px 0
            }

            .search-results h2 {
                margin: 0 0 8px;
                font-size: 1.15rem;
                color: #1e2f4d
            }

            .search-result {
                display: flex;
                flex-wrap: wrap;
                gap: 6px 12px;
                align-items: center;
                padding: 4px 0;
                border-bottom: 1px solid #e2e8f7
            }

            .search-results-head {
                display: flex;
                flex-wrap: wrap;
                align-items: baseline;
                justify-content: space-between;
                gap: 4px 16px;
                color: var(--color-muted);
                font-size: 14px
            }

            .search-results-head a {
                color: var(--color-primary);
                font-weight: 600
            }

            .search-result > * {
                min-width: 0;
                max-width: 100%;
                overflow-wrap: anywhere
            }

            .search-result:last-child {
                border: 0;
                padding-bottom: 0
            }

            .search-result a {
                display: inline-flex;
                align-items: center;
                min-height: 44px;
                font-weight: 600;
                color: #1769d2
            }

            .search-result small {
                color: #677b9a
            }

            .search-empty {
                padding: 16px 0;
                color: #677b9a
            }


            @media(max-width:640px) {
                .record-search-form {
                    flex-direction: column
                }

                .record-search-form button {
                    padding: 12px
                }
            }
        </style>
    @endpush

    <section class="page record-search">
        <h1>{{ __('Search records') }}</h1>
        <p class="muted">{{ __('Search shipment references, B/L or AWB numbers, clients, and user accounts.') }}</p>
        <form class="record-search-form" action="/operations/search.php" method="get" role="search">
            <input data-suggest="shipment,client,user" type="search" name="q" value="{{ $q }}" placeholder="{{ __('Search records or users') }}"
                aria-label="{{ __('Search records or users') }}" autofocus>
            <button type="submit">{{ __('Search') }}</button>
        </form>

        @if ($q === '')
            <div class="search-results search-empty">{{ __('Enter a search term to find records.') }}</div>
        @else
            <section class="search-results">
                <header class="search-results-head">
                    <h2>{{ __('Shipments') }}</h2>
                    @if ($totals['shipments'] > 0)
                        <span>@if ($totals['shipments'] > 20)Showing 20 of {{ number_format($totals['shipments']) }} · <a href="{{ route('admin.shipments', ['q' => $q]) }}">{{ __('View all') }}</a>@else{{ $totals['shipments'] }} {{ __('found') }} @endif</span>
                    @endif
                </header>
                @forelse ($shipments as $shipment)
                    <div class="search-result"><a
                            href="{{ route('shipments.show', $shipment->shipment_id) }}">{{ $shipment->reference_no }}</a><small>{{ $shipment->client?->client_name }}</small><small>{{ __((string) ($shipment->current_status)) }}</small>
                    </div>
                @empty<p class="search-empty">{{ __('No matching records.') }}</p>
                @endforelse
            </section>
            <section class="search-results">
                <header class="search-results-head">
                    <h2>{{ __('Clients') }}</h2>
                    @if ($totals['clients'] > 0)
                        <span>@if ($totals['clients'] > 20)Showing 20 of {{ number_format($totals['clients']) }} · <a href="{{ route('admin.clients', ['q' => $q]) }}">{{ __('View all') }}</a>@else{{ $totals['clients'] }} {{ __('found') }} @endif</span>
                    @endif
                </header>
                @forelse ($clients as $client)
                    <div class="search-result"><a
                            href="{{ route('admin.clients', ['id' => $client->client_id]) }}">{{ $client->client_name }}</a><small>{{ $client->email }}</small><small>{{ ucfirst($client->status) }}</small>
                    </div>
                @empty<p class="search-empty">{{ __('No matching records.') }}</p>
                @endforelse
            </section>
            <section class="search-results">
                <header class="search-results-head">
                    <h2>{{ __('User accounts') }}</h2>
                    @if ($totals['users'] > 0)
                        <span>@if ($totals['users'] > 20)Showing 20 of {{ number_format($totals['users']) }} · <a href="{{ route('admin.users', ['q' => $q]) }}">{{ __('View all') }}</a>@else{{ $totals['users'] }} {{ __('found') }} @endif</span>
                    @endif
                </header>
                @forelse ($users as $user)
                    <div class="search-result"><a
                            href="{{ route('admin.users', ['user_id' => $user->user_id]) }}">{{ $user->full_name }}</a><small>{{ $user->email }}</small><small>{{ ucfirst($user->role) }}
                            · {{ ucfirst($user->status) }}</small></div>
                @empty<p class="search-empty">{{ __('No matching records.') }}</p>
                @endforelse
            </section>
        @endif
    </section>
</x-app-layout>
