{{--
    FILE PURPOSE
    File   : resources/views/driver/done.blade.php
    Feature: Driver role
    Purpose: Confirmation after a delivery: what was recorded, the next delivery, and today's history.
--}}
<x-driver-layout :title="__('Delivered')">
    <div class="done-hero" role="status">
        <div class="done-ring"><svg class="i"><use href="#i-check"/></svg></div>
        <h1>{{ __('Delivered') }}</h1>
        <p>{{ __(':reference to :client', ['reference' => $shipment->reference_no, 'client' => $shipment->client?->client_name ?? '—']) }}<br>
            {{ __('Received by :name at :time.', ['name' => $delivery->received_by, 'time' => $delivery->delivered_at?->format('g:i A')]) }}<br>
            {{ __('The client and the office have been notified.') }}</p>
    </div>
    <div class="section">
        @if ($next)
            <div class="panel">
                <div class="row">@include('driver._badge', ['delivery' => $next])
                    <span class="time">{{ $next->timeLabel() }}</span></div>
                <p class="name">{{ $next->shipment->client?->client_name }}</p>
                <p class="addr"><svg class="i sm"><use href="#i-pin"/></svg>{{ $next->delivery_address ?: __('No delivery address yet') }}</p>
                <a class="btn btn-accent btn-block" href="{{ route('driver.show', $next->delivery_id) }}"><svg class="i"><use href="#i-truck"/></svg>{{ __('Open next delivery') }}</a>
            </div>
        @endif
        @if ($todayDone->isNotEmpty())
            <div class="panel history">
                <h2>{{ __('Today') }}</h2>
                @foreach ($todayDone as $item)
                    <div class="item"><span class="badge b-done">{{ __('Delivered') }}</span>
                        <div>{{ $item->shipment->client?->client_name }}<small>{{ $item->shipment->reference_no }} · {{ $item->delivered_at?->format('g:i A') }}</small></div></div>
                @endforeach
            </div>
        @endif
        <a class="btn btn-block" href="{{ route('driver.index') }}">{{ __('Back to my deliveries') }}</a>
    </div>
</x-driver-layout>
