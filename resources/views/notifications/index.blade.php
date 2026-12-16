{{--
    FILE PURPOSE
    File   : resources/views/notifications/index.blade.php
    Feature: Notifications
    Purpose: Notifications list page.
--}}

<x-app-layout title="{{ __('Notifications') }}" active="notifications">
    @push('styles')
        <link href="{{ asset('assets/css/staff.css') }}?v=11" rel="stylesheet">
        <link href="{{ asset('assets/css/shipments.css') }}?v=11" rel="stylesheet">
    @endpush

    <div class="page notification-page">
        @if (session('success'))
            <div class="flash" role="status">{{ session('success') }}</div>
        @endif
        <header class="page-head">
            <div>
                <h1>{{ __('Notifications') }}</h1>
            </div>
            @if ($unreadCount > 0)
                <form method="post" action="{{ route('notifications.mark-all-read') }}">@csrf<button class="btn btn-secondary"
                        type="submit">{{ __('Mark all as read') }}</button></form>
            @endif
        </header>
        <section class="notification-center-card fcard">
            <nav class="notification-tabs" aria-label="{{ __('Notification filter') }}"><a class="{{ $filter === 'all' ? 'active' : '' }}"
                    href="{{ route('notifications.index', ['filter' => 'all']) }}">{{ __('All') }}</a><a
                    class="{{ $filter === 'unread' ? 'active' : '' }}"
                    href="{{ route('notifications.index', ['filter' => 'unread']) }}">{{ __('Unread') }} <span>{{ $unreadCount > 99 ? '99+' : $unreadCount }}</span></a></nav>
            @if ($items->isNotEmpty())
                <ul class="notification-list">
                    @foreach ($items as $item)
                        @php($icon = $item->event_type === 'document' ? '▤' : ($item->event_type === 'date' ? '◷' : ($item->event_type === 'billing' ? '₱' : '↗')))
                        <li class="notification-item {{ $item->read_at ? '' : 'is-unread' }}"><span class="notification-type-icon"
                                aria-hidden="true">{{ $icon }}</span>
                            <div class="notification-copy">
                                <div class="notification-item-head">
                                    <strong>{{ $item->title }}</strong><time>{{ $item->created_at?->translatedFormat('M d, Y · g:i A') }}</time>
                                </div>
                                <p>{{ $item->message }}</p>
                                @if ($item->shipment && auth()->user()->role === 'driver')
                                    @php($driverDeliveryId = \App\Models\Delivery::query()->where('shipment_id', $item->shipment_id)->where('driver_user_id', auth()->id())->value('delivery_id'))
                                    @if ($driverDeliveryId)
                                        <a href="{{ route('driver.show', $driverDeliveryId) }}"
                                            data-notification-read="{{ $item->notification_id }}">{{ __('Open delivery') }} ·
                                            {{ $item->shipment->reference_no }}</a>
                                    @endif
                                @elseif ($item->shipment && auth()->user()->role !== 'client')
                                    <a href="{{ route('shipments.show', $item->shipment_id) }}"
                                        data-notification-read="{{ $item->notification_id }}">{{ __('View shipment') }} ·
                                        {{ $item->shipment->reference_no }}</a>
                                @endif
                            </div>
                            @if (!$item->read_at)
                                <span class="notification-unread-dot" aria-label="{{ __('Unread') }}"></span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @else
                <div class="notification-empty"><span
                        aria-hidden="true">◉</span><strong>{{ $filter === 'unread' ? __('You’re all caught up.') : __('No notifications yet.') }}</strong>
                    <p>{{ __('New shipment updates will appear here.') }}</p>
                    @if ($filter === 'unread')
                        <a href="{{ route('notifications.index', ['filter' => 'all']) }}">{{ __('View all notifications') }}</a>
                    @endif
                </div>
            @endif
            @if ($items->hasPages())
                <div class="notification-pagination">{{ $items->onEachSide(1)->links('staff.partials.pager') }}</div>
            @endif
        </section>
    </div>
</x-app-layout>
