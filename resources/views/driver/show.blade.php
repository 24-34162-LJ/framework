{{--
    FILE PURPOSE
    File   : resources/views/driver\show.blade.php
    Feature: Driver role
    Purpose: One delivery for the driver: drop-off, contact, cargo, progress, and the next step
             (Start trip, I've arrived, Proof of delivery, or Can't deliver).
--}}
@php
    $contactParts = array_map('trim', explode('·', (string) $delivery->receiving_contact));
    $contactPhone = collect($contactParts)->first(fn ($part) => preg_match('/^\+?[\d\s()-]{7,}$/', $part));
    $contactName = collect($contactParts)->first(fn ($part) => $part !== '' && $part !== $contactPhone);
    $initials = collect(preg_split('/\s+/', (string) $contactName))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    // Directions go to the map point found for the address (Google can't always read local addresses), else the address text.
    app(\App\Services\DeliveryGeocoder::class)->locate($delivery);
    $destination = $delivery->dest_lat !== null ? (float) $delivery->dest_lat.','.(float) $delivery->dest_lng : $delivery->delivery_address;
    $mapsUrl = $destination ? 'https://www.google.com/maps/dir/?api=1&travelmode=driving&dir_action=navigate&destination='.rawurlencode($destination) : null;
    $stepLabels = ['started' => 'Trip started', 'arrived' => 'Arrived at drop-off', 'delivered' => 'Delivered', 'failed' => 'Delivery attempt failed', 'delayed' => 'Running late', 'rescheduled' => 'New attempt planned by the office'];
@endphp
<x-driver-layout :title="$shipment->reference_no">
    <x-slot:header>
        <header class="appbar">
            <a class="icon-btn" href="{{ route('driver.index') }}" aria-label="{{ __('Back to deliveries') }}"><svg class="i"><use href="#i-back"/></svg></a>
            <h1>{{ $shipment->reference_no }} <span class="sub">{{ $shipment->client?->client_name }}</span></h1>
            @include('driver._badge')
        </header>
    </x-slot:header>

    <div class="section">
        <div class="btn-row">
            @if ($mapsUrl)
                <a class="btn" href="{{ $mapsUrl }}" target="_blank" rel="noopener"><svg class="i"><use href="#i-nav"/></svg>{{ __('Directions') }}</a>
            @else
                <span class="btn" aria-disabled="true"><svg class="i"><use href="#i-nav"/></svg>{{ __('No address') }}</span>
            @endif
            @if ($contactPhone)
                <a class="btn" href="tel:{{ preg_replace('/[^\d+]/', '', $contactPhone) }}"><svg class="i"><use href="#i-phone"/></svg>{{ __('Call') }}</a>
            @elseif ($shipment->assignedStaff?->phone)
                <a class="btn" href="tel:{{ preg_replace('/[^\d+]/', '', $shipment->assignedStaff->phone) }}"><svg class="i"><use href="#i-phone"/></svg>{{ __('Call office') }}</a>
            @else
                <span class="btn" aria-disabled="true"><svg class="i"><use href="#i-phone"/></svg>{{ __('No phone') }}</span>
            @endif
        </div>

        @if ($blocker)
            <div class="note warn" role="status"><svg class="i sm"><use href="#i-alert"/></svg>
                <span>{{ __('This delivery cannot start yet. Ask the office to check the shipment.') }} ({{ $blocker }})</span></div>
        @endif

        <section class="panel panel-drop" aria-labelledby="dropTitle">
            <h2 id="dropTitle">{{ __('Drop-off') }}</h2>
            <p class="addr" style="color:var(--ink);font-size:15px"><svg class="i sm"><use href="#i-pin"/></svg>{{ $delivery->delivery_address ?: __('No delivery address yet') }}</p>
            @include('shipments._delivery_map', ['delivery' => $delivery, 'mode' => 'driver'])
            @if ($contactName || $contactPhone)
                <div class="contact">
                    <div class="avatar" aria-hidden="true">{{ $initials ?: '?' }}</div>
                    <div class="who"><b>{{ $contactName ?: __('Receiving contact') }}</b>{{ $contactPhone }}</div>
                </div>
            @endif
            <dl class="kv">
                <dt>{{ __('Schedule') }}</dt>
                <dd>{{ $delivery->scheduled_date?->translatedFormat('M j, Y') ?? '—' }}{{ $delivery->timeLabel() ? ' · '.$delivery->timeLabel() : '' }}</dd>
                @if ($delivery->driver_notes)
                    <dt>{{ __('Instructions') }}</dt>
                    <dd><strong>{{ $delivery->driver_notes }}</strong></dd>
                @endif
                <dt>{{ __('Office contact') }}</dt>
                <dd>{{ $shipment->assignedStaff?->full_name ?? '—' }}</dd>
            </dl>
        </section>

        <section class="panel" aria-labelledby="cargoTitle">
            <h2 id="cargoTitle">{{ __('Cargo') }}</h2>
            <dl class="kv">
                @php($tripContainers = $delivery->tripContainers())
                @if ($tripContainers->isNotEmpty())
                    <dt>{{ __('Containers on this truck') }}</dt>
                    <dd>{{ $tripContainers->map(fn ($c) => trim($c->container_no.($c->size_type ? ' ('.$c->size_type.')' : '')))->implode(' · ') }}
                        @if ($tripContainers->count() < $shipment->containers->count())
                            <br><small>{{ __(':n of :total containers of this shipment', ['n' => $tripContainers->count(), 'total' => $shipment->containers->count()]) }}</small>
                        @endif</dd>
                @endif
                @if ($shipment->total_packages)
                    <dt>{{ __('Packages') }}</dt><dd>{{ number_format((int) $shipment->total_packages) }}</dd>
                @endif
                <dt>{{ __('Trucking') }}</dt><dd>{{ $delivery->trucker ?: '—' }}</dd>
                <dt>{{ __('Plate No.') }}</dt><dd>{{ $delivery->plate_no ?: '—' }}</dd>
            </dl>
        </section>

        <section class="panel panel-progress" aria-labelledby="progTitle">
            <h2 id="progTitle">{{ __('Progress') }}</h2>
            <ol class="steps">
                @forelse ($delivery->events as $event)
                    <li class="{{ $event->type === 'failed' ? 'fail' : 'done' }}"><span>{{ __($stepLabels[$event->type] ?? $event->type) }}
                        <small>{{ $event->created_at->translatedFormat('M j, g:i A') }}{{ $event->reasonLabel() ? ' · '.__($event->reasonLabel()) : '' }}</small></span></li>
                @empty
                    {{-- No driver events yet. The office can still have moved the delivery on, so follow its status. --}}
                    @if ($delivery->status === 'scheduled')
                        <li class="now"><span>{{ __('Scheduled') }}<small>{{ __('Start the trip when the truck leaves.') }}</small></span></li>
                    @elseif (in_array($delivery->status, ['in_transit', 'delivered'], true))
                        <li class="done"><span>{{ __('Trip started') }}
                            @if ($delivery->started_at)<small>{{ $delivery->started_at->translatedFormat('M j, g:i A') }}</small>@endif</span></li>
                        @if ($delivery->arrived_at)
                            <li class="done"><span>{{ __('Arrived at drop-off') }}<small>{{ $delivery->arrived_at->translatedFormat('M j, g:i A') }}</small></span></li>
                        @endif
                        @if ($delivery->status === 'delivered')
                            <li class="done"><span>{{ __('Delivered') }}
                                @if ($delivery->delivered_at)<small>{{ $delivery->delivered_at->translatedFormat('M j, g:i A') }}</small>@endif</span></li>
                        @endif
                    @endif
                @endforelse
                @if ($delivery->status === 'in_transit')
                    <li class="now"><span>{{ $delivery->arrived_at ? __('Proof of delivery') : __('Arrive at drop-off') }}</span></li>
                @endif
            </ol>
        </section>

        @if ($delivery->status === 'delivered')
            @php($podEvent = $delivery->events->where('type', 'delivered')->last())
            <section class="panel" aria-labelledby="podTitle">
                <h2 id="podTitle">{{ __('Proof of delivery') }}</h2>
                <p><a class="btn btn-block" href="{{ route('delivery.receipt', $delivery->delivery_id) }}" target="_blank" rel="noopener"><svg class="i"><use href="#i-box"/></svg>{{ __('Delivery receipt') }}</a></p>
                <dl class="kv">
                    <dt>{{ __('Received by') }}</dt><dd>{{ $delivery->received_by }}</dd>
                    <dt>{{ __('Delivered') }}</dt><dd>{{ $delivery->delivered_at?->translatedFormat('M j, Y g:i A') }}</dd>
                    @if ($delivery->pod_remarks)<dt>{{ __('Remarks') }}</dt><dd>{{ $delivery->pod_remarks }}</dd>@endif
                </dl>
                @if ($podEvent && $podEvent->photos)
                    <div class="photos">
                        @foreach ($podEvent->photos as $i => $path)
                            <a class="photo" href="{{ route('delivery.proof.photo', [$podEvent->event_id, $i]) }}" target="_blank"><img src="{{ route('delivery.proof.photo', [$podEvent->event_id, $i]) }}" alt="{{ __('Delivery photo :n', ['n' => $i + 1]) }}" loading="lazy"></a>
                        @endforeach
                    </div>
                @endif
                @if ($delivery->pod_signature_path)
                    <img src="{{ route('delivery.proof.signature', $delivery->delivery_id) }}" alt="{{ __('Receiver signature') }}" style="width:100%;border:1px solid var(--border);border-radius:10px">
                @endif
            </section>
        @endif

        @if ($delivery->status === 'in_transit' && ! $delivery->arrived_at)
            <section class="panel panel-late" aria-labelledby="lateTitle">
                <h2 id="lateTitle">{{ __('Running late?') }}</h2>
                @if ($delivery->eta_at)
                    <p class="sub">{{ __('New arrival time sent: about :time', ['time' => $delivery->eta_at->format('g:i A')]) }}</p>
                @endif
                <form method="POST" action="{{ route('driver.delay', $delivery->delivery_id) }}" class="late-form" data-driver-step>@csrf
                    <input type="hidden" name="lat"><input type="hidden" name="lng">
                    <div class="field">
                        <label for="lateReason">{{ __('Reason') }}</label>
                        <select id="lateReason" class="input" name="reason" required>
                            <option value="">{{ __('Choose a reason') }}</option>
                            @foreach (\App\Models\DeliveryEvent::DELAY_REASONS as $key => $label)
                                <option value="{{ $key }}" @selected(old('reason') === $key)>{{ __($label) }}</option>
                            @endforeach
                        </select>
                        @error('reason')<span class="err-text">{{ $message }}</span>@enderror
                    </div>
                    <div class="field">
                        <label for="lateEta">{{ __('New arrival time') }}</label>
                        <input id="lateEta" class="input" type="time" name="eta" value="{{ old('eta', now()->addHour()->format('H:i')) }}" required>
                        @error('eta')<span class="err-text">{{ $message }}</span>@enderror
                    </div>
                    <div class="field">
                        <label for="lateNote">{{ __('Note (optional)') }}</label>
                        <input id="lateNote" class="input" type="text" name="note" maxlength="300" value="{{ old('note') }}">
                        @error('note')<span class="err-text">{{ $message }}</span>@enderror
                    </div>
                    <button class="btn btn-block" type="submit"><svg class="i"><use href="#i-clock"/></svg>{{ __('Send new arrival time') }}</button>
                </form>
            </section>
        @endif
    </div>

    @if (in_array($delivery->status, ['scheduled', 'in_transit'], true))
        <div class="sticky">
            @if ($delivery->status === 'scheduled' && ! $blocker)
                <form method="POST" action="{{ route('driver.start', $delivery->delivery_id) }}" data-driver-step data-undo="{{ __('Starting your trip…') }}">@csrf
                    <input type="hidden" name="lat"><input type="hidden" name="lng">
                    <button class="btn btn-accent btn-block" type="submit"><svg class="i"><use href="#i-truck"/></svg> {{ __('Start trip') }}</button>
                </form>
            @elseif ($delivery->status === 'in_transit' && ! $delivery->arrived_at)
                <form method="POST" action="{{ route('driver.arrive', $delivery->delivery_id) }}" data-driver-step data-undo="{{ __('Marking you as arrived…') }}">@csrf
                    <input type="hidden" name="lat"><input type="hidden" name="lng">
                    <button class="btn btn-accent btn-block" type="submit"><svg class="i"><use href="#i-pin"/></svg> {{ __("I've arrived") }}</button>
                </form>
            @elseif ($delivery->status === 'in_transit')
                <a class="btn btn-accent btn-block" href="{{ route('driver.proof', $delivery->delivery_id) }}"><svg class="i"><use href="#i-camera"/></svg>{{ __('Take proof of delivery') }}</a>
            @endif
            <a class="btn btn-danger-ghost btn-block" href="{{ route('driver.fail.form', $delivery->delivery_id) }}">{{ __("Can't deliver") }}</a>
        </div>
    @endif
</x-driver-layout>
