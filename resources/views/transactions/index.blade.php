{{--
    FILE PURPOSE
    File   : resources/views/transactions/index.blade.php
    Feature: Transactions
    Purpose: Transactions pages: list, link and correct a transaction.
--}}

<x-app-layout :title="$view === 'create' ? 'Link Transaction' : ($view === 'correct' ? 'Correct Transaction' : ($view === 'detail' ? 'Transaction Details' : 'Transactions'))" active="transactions">
    @push('styles')
        <link href="{{ asset('assets/css/staff.css') }}?v=11" rel="stylesheet">
        <link href="{{ asset('assets/css/shipments.css') }}?v=11" rel="stylesheet">
        <link href="{{ asset('assets/css/transactions.css') }}?v=18" rel="stylesheet">
    @endpush
    @push('scripts')
        <script src="{{ asset('assets/js/transactions.js') }}" defer></script>
    @endpush
    @php($isClient = auth()->user()->role === 'client')
    <div class="page txn-page">
        @if (session('success'))
            <div class="txn-flash txn-flash-success" role="status">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="txn-flash txn-flash-error" role="alert">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="txn-flash txn-flash-error" role="alert">{{ $errors->first() }}</div>
        @endif
        @if ($view === 'list')
            <header class="page-head">
                <div>
                    <h1>{{ $isClient ? __('My Transactions') : (auth()->user()->role === 'admin' ? __('Transaction Management') : __('Transaction Worklist')) }}
                    </h1>
                    @if (auth()->user()->role === 'staff')
                        <p class="sub">{{ __('Transactions for shipments assigned to you.') }}</p>
                    @endif
                </div>
                @unless ($isClient)
                    <a class="btn btn-primary" href="{{ route('transactions.index', ['view' => 'create']) }}">{{ __('+ Link Existing Shipment') }}</a>
                @endunless
            </header>
            <section class="txn-stats five">
                <article class="fcard"><span>{{ __('Total Transactions') }}</span><strong>{{ number_format($stats['total']) }}</strong></article>
                <article class="fcard"><span>{{ __('Pending') }}</span><strong>{{ number_format($stats['pending']) }}</strong></article>
                <article class="fcard"><span>{{ __('Ongoing') }}</span><strong>{{ number_format($stats['ongoing']) }}</strong></article>
                <article class="fcard"><span>{{ __('Completed') }}</span><strong>{{ number_format($stats['completed']) }}</strong></article>
                <article class="fcard"><span>{{ __('Cancelled') }}</span><strong>{{ number_format($stats['cancelled']) }}</strong></article>
            </section>
            <section class="fcard txn-list">
                <form class="txn-filters" method="get" action="{{ route('transactions.index') }}"><label class="txn-search"><span
                            class="sr-only">{{ __('Search transactions') }}</span><input data-suggest="shipment,client,bill" name="q" value="{{ $filters['q'] }}"
                            placeholder="{{ __('Search transaction, client, shipment or bill') }}"></label>
                    @if (auth()->user()->role === 'admin')
                        <label class="sr-only" for="clientFilter">{{ __('Client') }}</label><select id="clientFilter" name="client_id">
                            <option value="">{{ __('All clients') }}</option>
                            @foreach ($clients as $client)
                                <option value="{{ $client->client_id }}" @selected($filters['client_id'] === $client->client_id)>{{ $client->client_name }}</option>
                            @endforeach
                        </select>
                    @endif
                    <label class="sr-only" for="statusFilter">
                        {{ __('Status') }}</label><select id="statusFilter" name="status">
                        <option value="">{{ __('All statuses') }}</option>
                        @foreach (['pending' => 'Pending', 'ongoing' => 'Ongoing', 'completed' => 'Completed', 'cancelled' => 'Cancelled'] as $key => $label)
                            <option value="{{ $key }}" @selected($filters['status'] === $key)>{{ __((string) ($label)) }}</option>
                        @endforeach
                    </select>
                    <span class="txn-date"><label for="txnStart">{{ __('From') }}</label><input id="txnStart" type="date" name="start"
                        value="{{ $filters['start'] }}" aria-label="{{ __('Created from') }}"></span><span class="txn-date"><label for="txnEnd">{{ __('To') }}</label><input id="txnEnd"
                        type="date" name="end" value="{{ $filters['end'] }}" aria-label="{{ __('Created to') }}"></span><button class="btn btn-secondary"
                        type="submit">{{ __('Apply') }}</button>
                </form>
                <div class="txn-table-scroll">
                    <table class="txn-table">
                        <thead>
                            <tr>
                                <th>{{ __('Transaction ID') }}</th>
                                @unless ($isClient)
                                    <th>{{ __('Client') }}</th>
                                @endunless
                                <th>
                                    {{ __('Shipment') }}</th>
                                <th>{{ __('Linked Bills') }}</th>
                                <th>{{ __('Status') }}</th>
                                <th>{{ __('Payment') }}</th>
                                <th>{{ __('Created') }}</th>
                                <th>{{ __('Completed') }}</th>
                                <th class="txn-action">{{ __('Action') }}</th>
                            </tr>
                        </thead>
                        <tbody id="transactionRows" data-more-phone="8">
                            @forelse ($transactions as $row)
                                <tr>
                                    <td data-label="{{ __('Transaction ID') }}"><a class="txn-code"
                                            href="{{ route('transactions.index', ['view' => 'detail', 'id' => $row->transaction_id]) }}">{{ __('TXN') }}-{{ \Illuminate\Support\Carbon::parse($row->created_at)->format('Y') }}-{{ str_pad((string) $row->transaction_id, 4, '0', STR_PAD_LEFT) }}</a>
                                    </td>
                                    @unless ($isClient)
                                        <td data-label="{{ __('Client') }}">{{ $row->client_name }}</td>
                                    @endunless
                                    <td data-label="{{ __('Shipment') }}">
                                        <a
                                            href="{{ route($isClient ? 'client.shipments.show' : 'shipments.show', $row->shipment_id) }}">{{ $row->reference_no }}</a>
                                    </td>
                                    <td data-label="{{ __('Linked Bills') }}">
                                        @php($mainBillId = $row->billing_id ?: $row->first_billing_id)
                                        @php($otherBills = max(0, (int) $row->bill_count - ($mainBillId ? 1 : 0)))
                                        @if ($mainBillId)
                                            {{-- One clear action: the bill numbers are a summary, "View" opens every bill on the transaction --}}
                                            <span class="txn-bill-cell">{{ ($row->billing_id ? $row->billing_no : $row->first_billing_no) ?: __('Bill') }}@if ($otherBills > 0)
                                                    <span class="txn-more-bills" title="{{ $row->bill_count }} bills for this shipment">+{{ $otherBills }}</span>
                                                @endif</span>
                                        @else—
                                        @endif
                                    </td>
                                    <td data-label="{{ __('Status') }}"><span
                                            class="txn-badge txn-{{ $row->status }}">{{ ucfirst($row->status) }}</span></td>
                                    @php($rowPayment = \App\Models\Transaction::paymentState((int) $row->bill_count, $row->bill_total, $row->bill_paid))
                                    <td data-label="{{ __('Payment') }}"><span
                                            class="txn-pay txn-pay-{{ $rowPayment['key'] }}">{{ $rowPayment['label'] }}</span></td>
                                    <td data-label="{{ __('Created') }}">{{ \Illuminate\Support\Carbon::parse($row->created_at)->translatedFormat('M d, Y') }}
                                    </td>
                                    <td data-label="{{ __('Completed') }}">
                                        {{ $row->completed_at ? \Illuminate\Support\Carbon::parse($row->completed_at)->translatedFormat('M d, Y') : '—' }}
                                    </td>
                                    <td data-label="{{ __('Action') }}" class="txn-action"><a class="txn-view-bills"
                                            href="{{ route('transactions.index', ['view' => 'detail', 'id' => $row->transaction_id]) }}{{ $row->bill_count > 0 ? '#bills' : '' }}"
                                            aria-label="View transaction for {{ $row->reference_no }}">{{ __('View') }}</a></td>
                            </tr>@empty<tr>
                                    <td colspan="{{ $isClient ? 8 : 9 }}" class="txn-empty">{{ __('No transactions match your filters.') }}</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <footer class="txn-pager"><span>{{ __('Showing') }} {{ $transactions->firstItem() ?? 0 }}–{{ $transactions->lastItem() ?? 0 }} {{ __('of') }}
                        {{ number_format($transactions->total()) }} {{ __('transactions') }}</span>
                    <nav aria-label="{{ __('Transaction pages') }}">
                        @if ($transactions->currentPage() > 1)
                            <a href="{{ $transactions->previousPageUrl() }}">{{ __('Previous') }}</a>
                        @endif
                        <span>
                            {{ __('Page') }} {{ $transactions->currentPage() }} {{ __('of') }} {{ $transactions->lastPage() }}</span>
                        @if ($transactions->hasMorePages())
                            <a href="{{ $transactions->nextPageUrl() }}">{{ __('Next') }}</a>
                        @endif
                    </nav>
                </footer>
            </section>
        @elseif ($view === 'create')
            <header class="page-head">
                <div>
                    <h1>{{ __('Link Existing Shipment') }}</h1>
                    <p class="sub">{{ __('Create the missing transaction record for a shipment that has no linked transaction.') }}</p>
                </div>
            </header>
            <form method="post" action="{{ route('transactions.store') }}" class="fcard txn-form">@csrf<label>{{ __('Shipment *') }}<select
                        name="shipment_id" id="txnShipment" required data-picker>
                        <option value="">{{ __('Choose an unlinked shipment') }}</option>
                        @foreach ($shipmentsToLink as $shipment)
                            <option value="{{ $shipment->shipment_id }}" @selected((string) old('shipment_id') === (string) $shipment->shipment_id)>{{ $shipment->reference_no }} ·
                                {{ $shipment->client?->client_name }} · {{ __((string) ($shipment->current_status)) }}</option>
                        @endforeach
                    </select>
                </label>
                <p class="txn-hint">{{ $shipmentsToLink->count() }} {{ __('eligible shipment') }}{{ $shipmentsToLink->count() === 1 ? '' : 's' }}{{ auth()->user()->role === 'staff' ? ' in your assignment scope' : '' }}.
                </p><label>{{ __('Billing record · Optional') }}<select name="billing_id" id="txnBill" data-picker>
                        <option value="">{{ __('No linked bill') }}</option>
                        @foreach ($linkBills as $bill)
                            <option data-shipment="{{ $bill->shipment_id }}" value="{{ $bill->billing_id }}" @selected((string) old('billing_id') === (string) $bill->billing_id)>
                                {{ $bill->billing_no }}</option>
                        @endforeach
                    </select>
                </label>
                <p class="txn-hint">{{ __('Only bills for the selected shipment and client can be linked.') }}</p>
                <footer><a class="btn btn-secondary" href="{{ route('transactions.index') }}">{{ __('Cancel') }}</a><button class="btn btn-primary"
                        type="submit" @disabled($shipmentsToLink->isEmpty())>{{ __('Save Transaction') }}</button></footer>
            </form>
        @elseif ($view === 'detail')
            @php($txnCode = 'TXN-' . \Illuminate\Support\Carbon::parse($record->created_at)->format('Y') . '-' . str_pad((string) $record->transaction_id, 4, '0', STR_PAD_LEFT))
            <header class="page-head">
                <div>
                    <h1>{{ $txnCode }}</h1>
                    <p class="sub">
                        {{ $isClient ? __('Your shipment transaction details') : __('Transaction details · ') . $record->client_name }} /
                        {{ $record->reference_no }}</p>
                </div>
                <div class="txn-head-actions"><a class="btn btn-secondary" href="{{ route('transactions.index') }}">{{ __('← Back to Transactions') }}</a><a
                        class="btn btn-primary"
                        href="{{ route($isClient ? 'client.shipments.show' : 'shipments.show', $record->shipment_id) }}">{{ __('View Shipment') }}</a></div>
            </header>
            <section class="fcard txn-overview">
                <div class="txn-overview-head">
                    <h2>{{ __('Transaction overview') }}</h2>
                    {{-- Two separate facts: shipment progress (status) and whether the shipment's bills are settled --}}
                    <div class="txn-states">
                        <span class="txn-state"><span class="txn-state-label">{{ __('Status') }}</span><span
                                class="txn-badge txn-{{ $record->status }}">{{ ucfirst($record->status) }}</span></span>
                        <span class="txn-state"><span class="txn-state-label">{{ __('Payment') }}</span><span
                                class="txn-pay txn-pay-{{ $payment['key'] }}">{{ $payment['label'] }}</span></span>
                    </div>
                </div>
                <dl>
                    <div>
                        <dt>{{ __('Transaction ID') }}</dt>
                        <dd>{{ $txnCode }}</dd>
                    </div>
                    @unless ($isClient)
                        <div>
                            <dt>{{ __('Client') }}</dt>
                            <dd>{{ $record->client_name }}</dd>
                        </div>
                    @endunless
                    <div>
                        <dt>{{ __('Shipment Reference') }}</dt>
                        <dd><a
                                href="{{ route($isClient ? 'client.shipments.show' : 'shipments.show', $record->shipment_id) }}">{{ $record->reference_no }}</a>
                        </dd>
                    </div>
                    <div>
                        <dt>{{ __('Linked Bills') }}</dt>
                        <dd>
                            @if ($bills->isNotEmpty())
                                <a href="#bills">{{ $bills->count() }} {{ $bills->count() === 1 ? 'bill' : 'bills' }}</a> ·
                                @money((float) $bills->sum('balance')) balance
                            @else—
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt>{{ __('Created Date') }}</dt>
                        <dd>{{ \Illuminate\Support\Carbon::parse($record->created_at)->translatedFormat('M d, Y · g:i A') }}</dd>
                    </div>
                    <div>
                        <dt>{{ __('Completed Date') }}</dt>
                        <dd>{{ $record->completed_at ? \Illuminate\Support\Carbon::parse($record->completed_at)->translatedFormat('M d, Y · g:i A') : __('Not completed') }}
                        </dd>
                    </div>
                </dl>
            </section>
            <section class="fcard txn-bills" id="bills">
                <div class="txn-overview-head">
                    <h2>{{ __('Bills for this shipment') }}</h2>
                    <span class="txn-hint">{{ $bills->count() }} {{ $bills->count() === 1 ? 'bill' : 'bills' }}</span>
                </div>
                @if ($bills->isEmpty())
                    <p class="txn-empty">{{ __('No bills have been created for') }} {{ $record->reference_no }} {{ __('yet.') }}</p>
                @else
                    <div class="txn-table-scroll">
                        <table class="txn-table txn-bills-table">
                            <thead>
                                <tr>
                                    <th>{{ __('Bill No.') }}</th>
                                    <th>{{ __('Bill date') }}</th>
                                    <th>{{ __('Due date') }}</th>
                                    <th class="num">{{ __('Total') }}</th>
                                    <th class="num">{{ __('Verified paid') }}</th>
                                    <th class="num">{{ __('Balance') }}</th>
                                    <th>{{ __('Payment') }}</th>
                                    <th class="txn-action">{{ __('Action') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($bills as $bill)
                                    <tr>
                                        <td data-label="{{ __('Bill No.') }}"><a
                                                href="{{ route('billing.index', ['view' => 'detail', 'id' => $bill->billing_id]) }}">{{ $bill->billing_no }}</a>
                                        </td>
                                        <td data-label="{{ __('Bill date') }}">{{ $bill->billing_date ? \Illuminate\Support\Carbon::parse($bill->billing_date)->translatedFormat('M d, Y') : '—' }}</td>
                                        <td data-label="{{ __('Due date') }}">{{ $bill->due_date ? \Illuminate\Support\Carbon::parse($bill->due_date)->translatedFormat('M d, Y') : '—' }}</td>
                                        <td data-label="{{ __('Total') }}" class="num">@money((float) $bill->total_amount)</td>
                                        <td data-label="{{ __('Verified paid') }}" class="num">@money((float) $bill->amount_paid)</td>
                                        <td data-label="{{ __('Balance') }}" class="num">@money((float) $bill->balance)</td>
                                        <td data-label="{{ __('Payment') }}"><span
                                                class="txn-pay txn-pay-{{ $bill->payment_status }}">{{ ucfirst($bill->payment_status) }}</span></td>
                                        <td data-label="{{ __('Action') }}" class="txn-action"><a class="txn-view-bills"
                                                href="{{ route('billing.index', ['view' => 'detail', 'id' => $bill->billing_id]) }}"
                                                aria-label="View bill {{ $bill->billing_no }}">{{ __('View bill') }}</a></td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr>
                                    <th colspan="3">{{ __('Shipment total') }}</th>
                                    <th class="num">@money((float) $bills->sum('total_amount'))</th>
                                    <th class="num">@money((float) $bills->sum('amount_paid'))</th>
                                    <th class="num">@money((float) $bills->sum('balance'))</th>
                                    <th colspan="2"></th>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                @endif
            </section>
            <div class="txn-detail-grid">
                <section class="fcard">
                    <h2>{{ $isClient ? __('Shipment milestones') : __('Status history') }}</h2>
                    <p class="txn-hint">
                        {{ $isClient ? __('Progress recorded by the AstraTrack operations team.') : __('Every transaction event is recorded with its source and time.') }}
                    </p>
                    @if ($history->isEmpty())
                        <p class="txn-empty">{{ __('No transaction history has been recorded.') }}</p>
                    @endif
                    <ol class="txn-history">
                        @foreach ($history as $entry)
                            <li><span class="txn-history-dot"></span><strong>{{ $entry->event_type }}</strong>
                                <p>{{ $entry->description ?: '—' }}</p>
                                <small>{{ $isClient ? __('Operations team') : ($entry->performedBy?->full_name ?: __('System')) }} ·
                                    {{ $entry->created_at?->translatedFormat('M d, Y · g:i A') }}</small>
                            </li>
                        @endforeach
                    </ol>
                </section>
                <aside class="fcard txn-linked">
                    <h2>{{ __('Linked shipment') }}</h2><a
                        href="{{ route($isClient ? 'client.shipments.show' : 'shipments.show', $record->shipment_id) }}">{{ $record->reference_no }}</a>
                    <p>{{ __('Current shipment stage:') }} <strong>{{ __((string) ($record->shipment_status)) }}</strong></p><span
                        class="txn-badge txn-{{ $record->status }}">{{ ucfirst($record->status) }}</span>
                    <p class="txn-hint">{{ __('Transaction status follows shipment progress: delivered shipments complete the transaction. Payment is tracked separately from the shipment\'s bills.') }}</p><a
                        class="btn btn-secondary"
                        href="{{ route($isClient ? 'client.shipments.show' : 'shipments.show', $record->shipment_id) }}">{{ __('View Shipment') }}</a>
                    @if ($bills->isNotEmpty())
                        <a class="btn btn-secondary" href="{{ route('billing.index', $bills->count() === 1 ? ['view' => 'detail', 'id' => $bills->first()->billing_id] : ['q' => $record->reference_no]) }}">{{ $bills->count() === 1 ? __('View Bill') : __('View Bills (') . $bills->count() . ')' }}</a>
                        @endif @if (auth()->user()->role === 'admin' && $suggestedStatus !== $record->status && !$record->archived_at)
                            <a class="btn btn-secondary"
                                href="{{ route('transactions.index', ['view' => 'correct', 'id' => $record->transaction_id]) }}">{{ __('Authorized correction') }}</a>
                        @endif
                </aside>
            </div>
        @elseif ($view === 'correct')
            @php($txnCode = 'TXN-' . \Illuminate\Support\Carbon::parse($record->created_at)->format('Y') . '-' . str_pad((string) $record->transaction_id, 4, '0', STR_PAD_LEFT))
            <header class="page-head">
                <div>
                    <h1>{{ __('Correct Transaction') }}</h1>
                    <p class="sub">{{ __('Authorized correction') }} · {{ $txnCode }} / {{ $record->client_name }}</p>
                </div>
            </header>
            <aside class="txn-warning">{{ __('Transaction status normally follows shipment progress. A manual repair requires administrator authority and an audit reason.') }}</aside>
            <form method="post" action="{{ route('transactions.correct') }}" class="fcard txn-form">@csrf<input type="hidden"
                    name="transaction_id" value="{{ $record->transaction_id }}">
                <div class="txn-correction-states">
                    <div><span>{{ __('Current status') }}</span><strong>{{ ucfirst($record->status) }}</strong></div><b>→</b>
                    <div><span>{{ __('Shipment stage') }}</span><strong>{{ __((string) ($record->shipment_status)) }}</strong></div>
                </div>
                @if ($suggestedStatus === $record->status || $record->archived_at)
                <p class="txn-hint"><strong>{{ $record->archived_at ? __('This shipment is archived. Reopen it before correcting its transaction.') : __('This transaction already matches its shipment, so there is nothing to correct.') }}</strong></p>
                <footer><a class="btn btn-secondary"
                        href="{{ route('transactions.index', ['view' => 'detail', 'id' => $record->transaction_id]) }}">{{ __('Back to transaction') }}</a></footer>
                @else
                <label>{{ __('Corrected status') }}<select disabled>
                        <option>{{ ucfirst($suggestedStatus) }}</option>
                    </select></label>
                <p class="txn-hint">{{ __('The suggested status is derived from the linked shipment stage.') }}</p><label>{{ __('Correction reason *') }}
                    <textarea name="reason" minlength="5" maxlength="255" required>{{ old('reason') }}</textarea>
                </label><label class="txn-confirm"><input type="checkbox" name="confirm" value="1" required><span>{{ __('I confirm this correction matches shipment progress and will be recorded in history.') }}</span></label>
                <footer><a class="btn btn-secondary"
                        href="{{ route('transactions.index', ['view' => 'detail', 'id' => $record->transaction_id]) }}">{{ __('Cancel') }}</a><button
                        class="btn btn-primary" type="submit">Confirm &amp; Save Correction</button>
                </footer>
                @endif
            </form>
        @endif
    </div>
</x-app-layout>
