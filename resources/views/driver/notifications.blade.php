{{--
    FILE PURPOSE
    File   : resources/views/driver/notifications.blade.php
    Feature: Driver role
    Purpose: The driver's notifications, in the same frame as the other driver pages. Each update links
             to the driver's own delivery for that shipment.
--}}

<x-driver-layout :title="__('Notifications')" active="notifications">
    <x-slot:header>
        <header class="appbar">
            <div style="flex:1">
                <h1>{{ __('Notifications') }}</h1>
                <div class="sub">{{ $unreadCount }} {{ __('Unread') }}</div>
            </div>
            @if ($unreadCount > 0)
                <form method="post" action="{{ route('notifications.mark-all-read') }}">@csrf
                    <button class="link-btn" type="submit">{{ __('Mark all as read') }}</button>
                </form>
            @endif
        </header>
    </x-slot:header>

    <nav class="tabs" aria-label="{{ __('Notification filter') }}">
        <a class="tab" href="{{ route('notifications.index', ['filter' => 'all']) }}" @if ($filter === 'all') aria-current="page" @endif>{{ __('All') }}</a>
        <a class="tab" href="{{ route('notifications.index', ['filter' => 'unread']) }}" @if ($filter === 'unread') aria-current="page" @endif>{{ __('Unread') }}</a>
    </nav>

    @if ($items->count())
        @php($deliveryIds = \App\Models\Delivery::query()->where('driver_user_id', auth()->id())->whereIn('shipment_id', $items->pluck('shipment_id')->filter())->pluck('delivery_id', 'shipment_id'))
        <div class="list notes-list">
            @foreach ($items as $item)
                @php($deliveryId = $item->shipment_id ? ($deliveryIds[$item->shipment_id] ?? null) : null)
                <article class="card note-card {{ $item->read_at ? '' : 'unread' }}">
                    <div class="row">
                        <span class="name">{{ $item->title }}</span>
                        @if (! $item->read_at)<span class="badge b-route">{{ __('Unread') }}</span>@endif
                    </div>
                    <p class="addr">{{ $item->message }}</p>
                    <div class="row">
                        <span class="time-sm">{{ $item->created_at?->translatedFormat('M d, Y · g:i A') }}</span>
                        @if ($deliveryId)
                            <a class="link-btn" href="{{ route('driver.show', $deliveryId) }}" data-read-url="{{ route('notifications.read', $item->notification_id) }}">{{ __('Open delivery') }} · {{ $item->shipment?->reference_no }}</a>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
        @if ($items->hasPages())
            <div class="pager">
                @if ($items->previousPageUrl())<a class="btn" href="{{ $items->previousPageUrl() }}">{{ __('Previous') }}</a>@endif
                @if ($items->nextPageUrl())<a class="btn" href="{{ $items->nextPageUrl() }}">{{ __('Next') }}</a>@endif
            </div>
        @endif
    @else
        <div class="empty">
            <svg class="i"><use href="#i-bell"/></svg>
            <p>{{ $filter === 'unread' ? __('You’re all caught up.') : __('No notifications yet.') }}</p>
        </div>
    @endif
</x-driver-layout>
