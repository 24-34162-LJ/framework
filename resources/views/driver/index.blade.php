{{--
    FILE PURPOSE
    File   : resources/views/driver/index.blade.php
    Feature: Driver role
    Purpose: My Deliveries: the deliveries assigned to the logged-in driver (Today, Upcoming, Done).
--}}
<x-driver-layout :title="__('My Deliveries')">
    <x-slot:header>
        <header class="appbar">
            <h1>{{ __('My Deliveries') }}
                <span class="sub">{{ now()->translatedFormat('D, M j') }} · {{ auth()->user()->full_name }}</span></h1>
            <form method="POST" action="{{ route('logout') }}">@csrf
                <button class="icon-btn" type="submit" aria-label="{{ __('Logout') }}" title="{{ __('Logout') }}"><svg class="i"><use href="#i-logout"/></svg></button>
            </form>
        </header>
    </x-slot:header>

    <div class="summary">
        <div class="stat"><b>{{ $counts['today'] }}</b><span>{{ __('To deliver') }}</span></div>
        <div class="stat"><b>{{ $counts['delivered'] }}</b><span>{{ __('Delivered today') }}</span></div>
        <div class="stat"><b>{{ $counts['failed'] }}</b><span>{{ __('Failed today') }}</span></div>
    </div>

    <nav class="tabs" aria-label="{{ __('Delivery lists') }}">
        @foreach (['today' => 'Today', 'upcoming' => 'Upcoming', 'done' => 'Done'] as $key => $label)
            <a class="tab" href="{{ route('driver.index', $key === 'today' ? [] : ['tab' => $key]) }}" @if ($tab === $key) aria-current="page" @endif>{{ __($label) }}</a>
        @endforeach
    </nav>

    <div class="list">
        @forelse ($deliveries as $delivery)
            @php
                $shipment = $delivery->shipment;
                $when = $delivery->status === 'delivered' && $delivery->delivered_at ? $delivery->delivered_at
                    : ($delivery->scheduled_time ? \Carbon\Carbon::parse($delivery->scheduled_time) : null);
            @endphp
            <a class="stop {{ $delivery->status === 'in_transit' ? 'current' : '' }}" href="{{ route('driver.show', $delivery->delivery_id) }}">
                <div class="stop-when">
                    <span class="stop-no">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                    <time>{{ $when ? $when->format('g:i') : '—' }}</time>
                    <small>{{ $when ? $when->format('A') : __('Any time') }}@if ($delivery->scheduled_date && ! $delivery->scheduled_date->isToday() && $delivery->status !== 'delivered') · {{ $delivery->scheduled_date->translatedFormat('M j') }}@endif</small>
                </div>
                <div class="stop-body">
                    @include('driver._badge')
                    <p class="name">{{ $shipment->client?->client_name ?? '—' }}</p>
                    <p class="addr">{{ $delivery->delivery_address ?: __('No delivery address yet') }}</p>
                    <p class="ref-line">{{ collect([$shipment->reference_no, $delivery->plate_no, $shipment->containers->isNotEmpty() ? trans_choice(':count container|:count containers', $shipment->containers->count()) : null])->filter()->implode(' · ') }}</p>
                </div>
                <svg class="i stop-go" aria-hidden="true"><use href="#i-chev"/></svg>
            </a>
        @empty
            <div class="empty">
                <svg class="i"><use href="#i-truck"/></svg>
                <p>{{ match ($tab) {
                    'upcoming' => __('No upcoming deliveries.'),
                    'done' => __('No finished deliveries in the last 30 days.'),
                    default => __('No deliveries for today. New assignments from the office appear here.'),
                } }}</p>
            </div>
        @endforelse
    </div>
</x-driver-layout>
