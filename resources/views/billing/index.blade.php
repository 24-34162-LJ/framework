{{--
    FILE PURPOSE
    File   : resources/views/billing/index.blade.php
    Feature: Billing
    Purpose: Billing pages: list, create bill and bill details.
--}}

@php
    $isClientTitle = auth()->user()->role === 'client';
    $pageTitle = match ($view) {
        'detail' => $bill->billing_no,
        'create' => 'Create Bill',
        'review' => 'Payment Review',
        'record' => 'Record Payment',
        'submit' => 'Submit Payment Evidence',
        default => $isClientTitle ? 'My Billing & Payments' : 'Billing Overview',
    };
@endphp
<x-app-layout :title="$pageTitle" active="billing">
    @push('styles')
        <link href="{{ asset('assets/css/staff.css') }}?v=11" rel="stylesheet">
        <link href="{{ asset('assets/css/shipments.css') }}?v=11" rel="stylesheet">
        <link href="{{ asset('assets/css/billing.css') }}?v=24" rel="stylesheet">
    @endpush
    @push('scripts')
        <script src="{{ asset('assets/js/billing.js') }}?v=9" defer></script>
    @endpush
    @php($isClient = auth()->user()->role === 'client')
    <div class="page bill-page">
        @if (session('success'))
            <div class="bill-flash bill-flash-success" role="status">{{ session('success') }}</div>
        @endif
        @if (session('warnings'))
            <div class="bill-flash bill-flash-warning" role="status"><strong>{{ __('Check this bill against Customs Details:') }}</strong>
                <ul>
                    @foreach ((array) session('warnings') as $warning)
                        <li>{{ $warning }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        @if (session('error'))
            <div class="bill-flash bill-flash-error" role="alert">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="bill-flash bill-flash-error" role="alert">{{ $errors->first() }}</div>
        @endif

        @if ($view === 'list')
            <header class="page-head bill-head">
                <div>
                    <h1>{{ $isClient ? __('My Billing & Payments') : (auth()->user()->role === 'admin' ? __('Billing Overview') : __('Billing Worklist')) }}
                    </h1>
                    @if (auth()->user()->role === 'staff')
                        <p class="sub">{{ __('Bills for shipments assigned to you.') }}</p>
                    @endif
                </div>
                @unless ($isClient)
                    <div class="bill-head-actions"><a class="btn btn-secondary"
                            href="{{ route('billing.index', ['view' => 'review']) }}">{{ __('Payment Review') }}{{ $stats->pending_count ? ' · ' . $stats->pending_count : '' }}</a><a class="btn btn-primary"
                            href="{{ route('billing.index', ['view' => 'create']) }}">{{ __('+ Create Bill') }}</a></div>
                @endunless
            </header>
            <section class="bill-stats">
                <article class="fcard"><span>{{ __('Total Billed') }}</span><strong>@money((float) $stats->billed)</strong></article>
                <article class="fcard"><span>{{ __('Verified Payments') }}</span><strong>@money((float) $stats->paid)</strong><small>{{ __('Verified entries only') }}</small>
                </article>
                <article class="fcard">
                    <span>{{ $isClient ? __('Balance Due') : __('Outstanding Balance') }}</span><strong>@money((float) $stats->balance)</strong>@if ($stats->overdue_count > 0)<small class="bill-overdue">@money($stats->overdue_amount) {{ __('overdue') }} · {{ trans_choice(':count bill|:count bills', $stats->overdue_count) }}@if (auth()->user()->role === 'admin') · <a href="{{ route('admin.reports', ['report' => 'billing']) }}">{{ __('See aging') }}</a>@endif</small>@else<small>{{ __('Nothing overdue') }}</small>@endif<small>{{ __('Pending and rejected payments do not reduce this balance') }}</small>
                </article>
                <article class="fcard">
                    <span>{{ $isClient ? __('Unpaid Bills') : __('Payments Pending Verification') }}</span><strong>{{ $isClient ? number_format((int) ($stats->unpaid_bills ?? 0)) . ' bills' : number_format((int) $stats->pending_count) . ' · ' . \App\Support\Money::text($stats->pending_amount) }}</strong>
                    @unless ($isClient)
                        <small>{{ __('Awaiting review') }}</small>
                    @endunless
                </article>
            </section>
            <section class="fcard bill-list-card" id="bills">
                <form class="bill-filters" method="get" action="{{ route('billing.index') }}"><label class="bill-search"><span
                            class="sr-only">{{ __('Search billing records') }}</span><input data-suggest="bill,client,shipment" name="q" value="{{ $filters['q'] }}"
                            placeholder="{{ $isClient ? __('Search Bill No. or Shipment Reference') : __('Search Bill No., Client, Shipment or Payment Reference') }}"></label>
                    @if (auth()->user()->role === 'admin')<label><span>{{ __('Client') }}</span><select name="client_id">
                                <option value="">{{ __('All clients') }}</option>
                                @foreach ($clientsForFilter as $client)
                                    <option value="{{ $client->client_id }}" @selected($filters['client_id'] === $client->client_id)>{{ $client->client_name }}
                                    </option>
                                @endforeach
                            </select>
                        </label>@endif
                    <label><span>{{ __('Bill Status') }}</span><select name="bill_status">
                            <option value="">{{ __('All statuses') }}</option>
                            @foreach (['unpaid' => 'Unpaid', 'partial' => 'Partially Paid', 'paid' => 'Paid'] as $key => $label)
                                <option value="{{ $key }}" @selected($filters['bill_status'] === $key)>{{ __((string) ($label)) }}</option>
                            @endforeach
                        </select>
                    </label>
                    @unless ($isClient)
                        <label><span>{{ __('Payment Status') }}</span><select name="payment_status">
                                <option value="">{{ __('All payment statuses') }}</option>
                                @foreach (['pending' => 'Pending Verification', 'verified' => 'Verified', 'rejected' => 'Rejected'] as $key => $label)
                                    <option value="{{ $key }}" @selected($filters['payment_status'] === $key)>{{ __((string) ($label)) }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endunless
                    <label><span>{{ __('Date From') }}</span><input type="date" name="start"
                            value="{{ $filters['start'] }}"></label><label><span>{{ __('Date To') }}</span><input type="date" name="end"
                            value="{{ $filters['end'] }}"></label><button class="btn btn-secondary" type="submit">{{ __('Apply Filters') }}</button>
                </form>
                <div class="bill-table-title">
                    <h2>{{ $isClient ? __('Your bills') : (auth()->user()->role === 'admin' ? __('All bills') : __('Your permitted bills')) }}</h2>
                    @if (auth()->user()->role === 'staff')
                        <span>{{ __('Assigned shipments only') }}</span>
                    @endif
                </div>
                @if ($bills->isEmpty())
                    <div class="bill-empty bill-carousel-empty"><strong>{{ __('No bills match your filters.') }}</strong><span>{{ __('Clear filters to see all available bills.') }}</span></div>
                @else
                    @php($statusLabels = ['unpaid' => 'Unpaid', 'partial' => 'Partially Paid', 'paid' => 'Paid'])
                    <div class="bill-table-wrap">
                        <table class="bill-table bill-list-table">
                            <thead>
                                <tr>
                                    <th scope="col">{{ __('Bill') }}</th>
                                    @unless ($isClient)
                                        <th scope="col">{{ __('Client') }}</th>
                                    @endunless
                                    <th scope="col">{{ __('Dates') }}</th>
                                    <th scope="col" class="num">{{ __('Total') }}</th>
                                    <th scope="col" class="num">{{ __('Verified paid') }}</th>
                                    <th scope="col" class="num">{{ __('Balance') }}</th>
                                    <th scope="col">{{ __('Status') }}</th>
                                    <th scope="col">{{ __('Actions') }}</th>
                                </tr>
                            </thead>
                            <tbody id="billRows" data-more-phone="8">
                                @foreach ($bills as $row)
                                    @php($overdue = $row->due_date && $row->due_date < now()->toDateString() && $row->balance > 0)
                                    <tr class="{{ $overdue ? 'is-overdue' : '' }}">
                                        <td data-label="{{ __('Bill') }}"><div><a class="bill-link"
                                                    href="{{ route('billing.index', ['view' => 'detail', 'id' => $row->billing_id]) }}">{{ $row->billing_no }}</a><small>{{ __('Shipment') }}
                                                    <a class="bill-shipment"
                                                        href="{{ route($isClient ? 'client.shipments.show' : 'shipments.show', $row->shipment_id) }}">{{ $row->reference_no }}</a></small>
                                                @if ((int) $row->pending_count > 0)
                                                    <small class="bill-pending-note">{{ (int) $row->pending_count }}
                                                        {{ __('payment') }}{{ (int) $row->pending_count === 1 ? '' : 's' }} {{ __('pending') }}</small>
                                                @endif
                                            </div></td>
                                        @unless ($isClient)
                                            <td data-label="{{ __('Client') }}"><div>{{ $row->client_name }}</div></td>
                                        @endunless
                                        <td data-label="{{ __('Dates') }}"><div>{{ __('Due date') }} {{ $row->due_date ? \Illuminate\Support\Carbon::parse($row->due_date)->translatedFormat('M d, Y') : '—' }}<small>{{ __('Billed') }}
                                                    {{ $row->billing_date ? \Illuminate\Support\Carbon::parse($row->billing_date)->translatedFormat('M d, Y') : '—' }}</small>
                                                @if ($overdue)
                                                    <small class="bill-overdue">{{ __('Overdue') }}</small>
                                                @endif
                                            </div></td>
                                        <td class="num" data-label="{{ __('Total') }}">@money((float) $row->total_amount)</td>
                                        <td class="num" data-label="{{ __('Verified paid') }}">@money((float) $row->amount_paid)</td>
                                        <td class="num" data-label="{{ __('Balance') }}">@money(max(0, (float) $row->balance))</td>
                                        <td data-label="{{ __('Status') }}"><span
                                                class="bill-status bill-status-{{ $row->payment_status }}">{{ __((string) ($statusLabels[$row->payment_status] ?? ucfirst($row->payment_status))) }}</span></td>
                                        <td data-label="{{ __('Actions') }}"><div class="bill-list-actions"><a class="bill-record-action"
                                                    href="{{ route('billing.index', ['view' => 'detail', 'id' => $row->billing_id]) }}">{{ __('View bill') }}</a>
                                                @if ((float) $row->balance > 0 && !$row->archived_at)
                                                    <a class="bill-record-action bill-record-action-primary"
                                                        href="{{ route('billing.index', ['view' => $isClient ? 'submit' : 'record', 'id' => $row->billing_id]) }}">{{ $isClient ? __('Submit payment') : __('Record payment') }}</a>
                                                @endif
                                            </div></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                <footer class="bill-table-foot"><span>{{ __('Showing') }} {{ $bills->firstItem() ?? 0 }}–{{ $bills->lastItem() ?? 0 }} {{ __('of') }} {{ number_format($totalBills) }}
                        {{ __('bill') }}{{ $totalBills === 1 ? '' : 's' }}</span>{{ $bills->onEachSide(1)->links('staff.partials.pager', ['anchor' => 'bills']) }}</footer>
            </section>
        @elseif ($view === 'create')
            <header class="page-head">
                <div>
                    <h1>{{ __('Create Bill') }}</h1>
                    <p class="sub">{{ __('Create an itemized bill for an active client shipment.') }}</p>
                </div>
            </header>
            @if ($prefill && !old('items'))
                <p class="bill-flash bill-flash-info" role="status">{{ __('Pre-filled from the Customs Details of') }} {{ $prefill['reference'] }}{{ $prefill['entry_no'] ? ' (Entry No. ' . $prefill['entry_no'] . ')' : '' }}. {{ __('Check the amount and due date, then save. The client is notified when the bill is saved.') }}</p>
            @endif
            <form method="post" action="{{ route('billing.store') }}" class="fcard bill-form" id="createBillForm">@csrf
                <section>
                    <h2>01 · {{ __('Client & Shipment') }}</h2>
                    <div class="bill-form-grid"><label>{{ __('Client *') }}<select id="billClient" name="client_id" required>
                                <option value="">{{ __('Choose a client') }}</option>
                                @foreach ($clients as $client)
                                    <option value="{{ $client->client_id }}" @selected((int) request('client_id') === (int) $client->client_id)>{{ $client->client_name }}
                                    </option>
                                @endforeach
                            </select>
                        </label><label>{{ __('Shipment *') }}<select name="shipment_id" id="billShipment" required data-picker>
                                <option value="">{{ request('client_id') ? __('Choose a shipment') : __('Choose a client first') }}</option>
                                @foreach ($shipments as $shipment)
                                    <option value="{{ $shipment->shipment_id }}" @selected((string) old('shipment_id', $prefill['shipment_id'] ?? request('shipment_id')) === (string) $shipment->shipment_id)>
                                        {{ $shipment->reference_no }} · {{ ucfirst($shipment->transaction_type) }} /
                                        {{ ucfirst($shipment->mode) }}</option>
                                @endforeach
                            </select>
                        </label><label>{{ __('Billing Date *') }}<input type="date" name="billing_date"
                                value="{{ old('billing_date', now()->toDateString()) }}" required></label><label>{{ __('Due Date *') }}<input
                                type="date" name="due_date" value="{{ old('due_date', now()->addDays(14)->toDateString()) }}"
                                required></label></div>
                    <p class="bill-hint">{{ __('Shipment choices are limited to the selected client.') }}
                        {{ auth()->user()->role === 'staff' ? __('Only shipments assigned to you are available.') : '' }}</p>
                </section>
                <section>
                    <h2>{{ __('02 · Itemized Charges') }}</h2>
                    <div class="bill-item-head"><span>{{ __('Charge Type') }}</span><span>{{ __('Description') }}</span><span>{{ __('Amount (PHP)') }}</span><span></span>
                    </div>
                    <div id="billItems">
                        @foreach (old('items', $prefill['items'] ?? [[]]) as $index => $oldItem)
                            <div class="bill-item-row"><select name="items[{{ $index }}][charge_type]" aria-label="{{ __('Charge type') }}" required>
                                    <option value="">{{ __('Select type') }}</option>
                                    @foreach (['Freight', 'Handling', 'Documentation', 'Duties and taxes', 'Customs-related charge', 'Other expense', 'Orange lane', 'Red lane', 'DEA examination', 'BOC Task Force'] as $type)
                                        <option @selected(($oldItem['charge_type'] ?? '') === $type)>{{ __((string) ($type)) }}</option>
                                    @endforeach
                                </select>
                                <input name="items[{{ $index }}][description]" data-suggest="charge_description" aria-label="{{ __('Description') }}" maxlength="255" placeholder="{{ __('Description') }}"
                                    value="{{ $oldItem['description'] ?? '' }}"><input name="items[{{ $index }}][amount]" aria-label="{{ __('Amount (PHP)') }}"
                                    type="number" min="0.01" step="0.01" required placeholder="0.00"
                                    value="{{ $oldItem['amount'] ?? '' }}"><button type="button" class="bill-remove"
                                    data-remove-bill-item aria-label="{{ __('Remove charge') }}" @disabled(count(old('items', $prefill['items'] ?? [[]])) <= 1)>×</button>
                            </div>
                        @endforeach
                    </div>
                    <button type="button" class="btn btn-secondary" id="addBillItem">{{ __('+ Add Charge') }}</button>
                    <div class="bill-total">{{ __('Total amount (PHP)') }} <strong>₱<span id="billTotal">0.00</span></strong></div>
                    <p class="bill-hint">{{ __('The total is calculated from charges. New bills start as Unpaid.') }}</p>
                </section>
                <footer><a class="btn btn-secondary" href="{{ route('billing.index') }}">{{ __('Cancel') }}</a><button class="btn btn-primary"
                        type="submit">{{ __('Save Bill') }}</button></footer>
            </form>
        @elseif ($view === 'review')
            <header class="page-head">
                <div>
                    <h1>{{ __('Payment Review') }}</h1>
                    <p class="sub">
                        {{ auth()->user()->role === 'admin' ? __('Review external payment evidence before updating a bill balance.') : __('Pending payments for your assigned shipments. Check the evidence, then verify or reject.') }}
                    </p>
                </div>
                <div class="bill-head-actions">
                    <a class="btn btn-secondary bill-back" href="{{ route('billing.index') }}"><svg viewBox="0 0 24 24" width="18"
                            height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                            stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>{{ __('Back to Billing & Payments') }}</a>
                </div>
            </header>
            @if ($reviewRows->isEmpty() && $reviewSearch !== '')
                <section class="fcard bill-review-empty" role="status">
                    <div class="bill-review-empty-copy">
                        <h2>{{ __('No pending payments match "') }}{{ $reviewSearch }}"</h2>
                        <p>{{ __('Try a different bill number, client, shipment or payment reference.') }}</p><a class="btn btn-secondary"
                            href="{{ route('billing.index', ['view' => 'review']) }}">{{ __('Clear search') }}</a>
                    </div>
                </section>
            @elseif ($reviewRows->isEmpty())
                <section class="fcard bill-review-empty" role="status">
                    <div class="bill-review-empty-icon" aria-hidden="true"><svg viewBox="0 0 48 48" fill="none">
                            <path
                                d="M12 8.5h24a3.5 3.5 0 0 1 3.5 3.5v24a3.5 3.5 0 0 1-3.5 3.5H12A3.5 3.5 0 0 1 8.5 36V12A3.5 3.5 0 0 1 12 8.5Z" />
                            <path d="M16 18h16M16 25h9M28 31l3 3 6-7" />
                        </svg></div>
                    <div class="bill-review-empty-copy">
                        <h2>{{ __('You\'re all caught up') }}</h2>
                        <p>{{ __('No payments are waiting for review. New payment submissions will appear here.') }}</p><a class="btn btn-secondary"
                            href="{{ route('billing.index') }}">{{ __('Back to billing') }}</a>
                    </div>
                </section>
            @else
                <div class="bill-review-layout">
                    <section class="fcard bill-review-list" aria-labelledby="reviewListTitle">
                        <h2 id="reviewListTitle">{{ __('Pending Review') }} · {{ number_format($reviewRows->total()) }}</h2>
                        @if ($reviewRows->total() > 10 || $reviewSearch !== '')
                            <form class="bill-review-search" method="get" action="{{ route('billing.index') }}" role="search">
                                <input type="hidden" name="view" value="review">
                                <input data-suggest="bill,client,shipment" type="search" name="q" value="{{ $reviewSearch }}" placeholder="{{ __('Search bill, client or reference') }}"
                                    aria-label="{{ __('Search pending payments') }}">
                                <button class="btn btn-secondary" type="submit">{{ __('Search') }}</button>
                            </form>
                        @endif
                        @foreach ($reviewRows as $payment)
                            @php($isSelected = $reviewSelected && $reviewSelected->payment_id === $payment->payment_id)
                            <a class="bill-review-item{{ $isSelected ? ' is-selected' : '' }}" @if ($isSelected) aria-current="true" @endif
                                href="{{ route('billing.index', array_filter(['view' => 'review', 'q' => $reviewSearch, 'page' => $reviewRows->currentPage() > 1 ? $reviewRows->currentPage() : null, 'payment' => $payment->payment_id])) }}#reviewPanel"><strong>{{ $payment->billing_no }}</strong><span>{{ $payment->client_name }}
                                    ·
                                    @money((float) $payment->amount)</span><small>{{ \Illuminate\Support\Carbon::parse($payment->payment_date)->translatedFormat('M d, Y') }}
                                    · {{ $payment->payment_method }}</small>@if ($payment->staff_checked_by)<span
                                        class="bill-review-chip">{{ __('Checked by staff · awaiting admin') }}</span>@endif</a>
                        @endforeach
                        {{ $reviewRows->appends(['payment' => null])->onEachSide(0)->links('staff.partials.pager') }}
                    </section>
                    @php($p = $reviewSelected)
                    @php($exceeds = round((float) $p->amount * 100) > round((float) $p->balance * 100))
                    @php($role = auth()->user()->role)
                    @php($large = \App\Models\Payment::needsAdminApproval($p->amount))
                    @php($threshold = \App\Support\Money::text(config('billing.admin_approval_threshold')))
                    <section class="fcard bill-review-detail" id="reviewPanel" aria-labelledby="reviewPanelTitle">
                        <header class="bill-review-detail-head">
                            <div>
                                <h2 id="reviewPanelTitle">{{ $p->billing_no }}</h2>
                                <p>{{ $p->client_name }} · {{ $p->shipment_reference }}</p>
                            </div>
                            <span class="payment-state payment-state-pending">{{ $p->staff_checked_by ? __('Awaiting admin approval') : __('Pending') }}</span>
                        </header>
                        <div class="bill-review-amount">
                            <span>{{ __('Payment amount') }}</span>
                            <strong>@money((float) $p->amount)</strong>
                        </div>
                        <dl class="bill-review-facts">
                            <div><dt>{{ __('Payment date') }}</dt><dd>{{ \Illuminate\Support\Carbon::parse($p->payment_date)->translatedFormat('M d, Y') }}</dd></div>
                            <div><dt>{{ __('Method') }}</dt><dd>{{ $p->payment_method ?: '—' }}</dd></div>
                            <div><dt>{{ __('Reference number') }}</dt><dd>{{ $p->reference_no ?: '—' }}</dd></div>
                            <div><dt>{{ __('Recorded by') }}</dt><dd>{{ $p->recorded_by_name ?: '—' }}</dd></div>
                            <div><dt>{{ __('Bill total') }}</dt><dd>@money((float) $p->total_amount)</dd></div>
                            <div><dt>{{ __('Outstanding now') }}</dt><dd>@money(max(0, (float) $p->balance))</dd></div>
                            @if ($p->staff_checked_by)
                                <div><dt>{{ __('Staff check') }}</dt><dd>{{ $p->staff_checked_name ?: __('Staff') }} ·
                                        {{ \Illuminate\Support\Carbon::parse($p->staff_checked_at)->translatedFormat('M d, Y · g:i A') }}</dd></div>
                            @endif
                        </dl>
                        @if ($large && ! $p->staff_checked_by && $role === 'staff')
                            <p class="bill-review-note">{{ __('This payment is') }} {{ $threshold }} {{ __('or more. Your check sends it to an administrator, who gives the final approval before the bill balance changes.') }}</p>
                        @endif
                        <div class="bill-review-evidence">
                            <span>{{ __('Evidence') }}</span>
                            @if ($p->proof_file_path)
                                <a href="{{ route('billing.evidence', $p->payment_id) }}">{{ __('Download evidence') }}</a>
                            @else
                                <em>{{ __('No file attached') }}</em>
                            @endif
                            <a class="btn btn-secondary" href="{{ route('billing.index', ['view' => 'detail', 'id' => $p->billing_id]) }}#payment-{{ $p->payment_id }}">{{ __('Open bill') }}</a>
                        </div>
                        @if ($exceeds)
                            <p class="bill-review-warning" role="note">{{ __('This amount is more than the bill\'s outstanding balance, so it cannot be verified. Reject it and ask the submitter to correct the amount.') }}</p>
                        @endif
                        <footer class="bill-review-foot">
                            @php($ownPayment = auth()->user()->role === 'staff' && (int) $p->recorded_by === (int) auth()->user()->user_id)
                            @php($adminOwn = $role === 'admin' && (int) $p->recorded_by === (int) auth()->user()->user_id
                                && (! $p->staff_checked_by || (int) $p->staff_checked_by === (int) auth()->user()->user_id))
                            @if ($ownPayment)
                                <span class="bill-muted">{{ __('You recorded this payment, so another person must verify it.') }}</span>
                            @elseif ($role === 'staff' && $p->staff_checked_by)
                                <span class="bill-muted">{{ __('Checked') }}{{ (int) $p->staff_checked_by === (int) auth()->user()->user_id ? ' by you' : '' }} · {{ __('waiting for an administrator\'s final approval.') }}</span>
                            @elseif (in_array($role, ['admin', 'staff'], true))
                                <form method="post" action="{{ route('billing.payments.review') }}" class="bill-review-decision">@csrf
                                    <input type="hidden" name="payment_id" value="{{ $p->payment_id }}"><input type="hidden" name="return" value="review">
                                    @if ($adminOwn)
                                        <p class="bill-review-note" role="note">{{ __('You recorded this payment, so another person must verify it.') }}</p>
                                    @endif
                                    <label class="bill-review-reason"><span>{{ __('Reason if rejecting') }} <small>{{ __('(sent to the client)') }}</small></span>
                                        <input type="text" name="reason" maxlength="150" value="{{ old('reason') }}"
                                            placeholder="{{ __('e.g. Reference number not found in our bank account') }}"></label>
                                    <button class="btn btn-secondary bill-reject" name="decision" value="rejected"
                                        data-confirm="Reject this payment? The bill balance will remain unchanged.">{{ __('Reject') }}</button>
                                    @if ($adminOwn)
                                        {{-- The note above explains why there is no Verify button. --}}
                                    @elseif ($role === 'staff' && $large)
                                        <button class="btn btn-primary bill-verify-primary" name="decision" value="verified" @disabled($exceeds)
                                            data-confirm="Send ₱{{ number_format((float) $p->amount, 2) }} to an administrator for final approval? The bill balance does not change yet.">{{ __('Check & send to admin') }}</button>
                                    @else
                                        <button class="btn btn-primary bill-verify-primary" name="decision" value="verified" @disabled($exceeds)
                                            data-confirm="Verify ₱{{ number_format((float) $p->amount, 2) }}? This reduces the bill balance.">{{ $p->staff_checked_by ? __('Approve payment') : __('Verify payment') }}</button>
                                    @endif
                                </form>
                            @else
                                <span class="bill-muted">{{ __('Only an administrator can verify or reject this payment.') }}</span>
                            @endif
                        </footer>
                    </section>
                </div>
            @endif
            @if (auth()->user()->role === 'admin')
                <section class="fcard bill-spotcheck" aria-labelledby="spotcheckTitle">
                    <header>
                        <div>
                            <h2 id="spotcheckTitle">{{ __('Verified by staff · last 7 days') }}</h2>
                            <p>{{ __('Spot-check these. If one is wrong, open the bill and reverse the payment.') }}</p>
                        </div>
                        <span class="bill-muted">{{ $staffVerified->count() }} {{ $staffVerified->count() === 1 ? 'payment' : 'payments' }}</span>
                    </header>
                    @if ($staffVerified->isEmpty())
                        <p class="bill-spotcheck-empty">{{ __('No payments were verified by staff in the last 7 days.') }}</p>
                    @else
                        <div class="table-wrap">
                            <table class="bill-spotcheck-table">
                                <thead>
                                    <tr>
                                        <th>{{ __('Bill No.') }}</th>
                                        <th>{{ __('Client') }}</th>
                                        <th class="num">{{ __('Amount') }}</th>
                                        <th>{{ __('Method') }}</th>
                                        <th>{{ __('Verified by') }}</th>
                                        <th>{{ __('Verified') }}</th>
                                        <th class="bill-action">{{ __('Action') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($staffVerified as $row)
                                        <tr>
                                            <td data-label="{{ __('Bill No.') }}"><a href="{{ route('billing.index', ['view' => 'detail', 'id' => $row->billing_id]) }}">{{ $row->billing_no }}</a></td>
                                            <td data-label="{{ __('Client') }}">{{ $row->client_name }}</td>
                                            <td data-label="{{ __('Amount') }}" class="num">@money((float) $row->amount)</td>
                                            <td data-label="{{ __('Method') }}">{{ $row->payment_method ?: '—' }}</td>
                                            <td data-label="{{ __('Verified by') }}">{{ $row->verified_by_name }}</td>
                                            <td data-label="{{ __('Verified') }}">{{ \Illuminate\Support\Carbon::parse($row->verified_at)->translatedFormat('M d, Y · g:i A') }}</td>
                                            <td data-label="{{ __('Action') }}" class="bill-action"><a class="bill-open"
                                                    href="{{ route('billing.index', ['view' => 'detail', 'id' => $row->billing_id]) }}#payment-{{ $row->payment_id }}">{{ __('Open bill') }}</a></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>
            @endif
        @elseif ($bill)
            @if ($view === 'detail')
                <header class="page-head bill-detail-head">
                    <div>
                        <h1>{{ $bill->billing_no }}</h1>
                        <p class="sub"><a
                                href="{{ route('billing.index') }}">{{ $isClient ? __('My Billing & Payments') : __('Billing & Payments') }}</a>
                            {{ __('· Bill details') }}</p>
                    </div>
                    <div class="bill-head-actions">
                        <a class="btn btn-secondary bill-back" href="{{ route('billing.index') }}"><svg viewBox="0 0 24 24" width="18"
                                height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>{{ __('Back to') }}
                            {{ $isClient ? __('My Billing & Payments') : __('Billing & Payments') }}</a>
                        @if ($bill->balance > 0 && !$bill->archived_at)
                            <a class="btn btn-primary"
                                href="{{ route('billing.index', ['view' => $isClient ? 'submit' : 'record', 'id' => $bill->billing_id]) }}">{{ $isClient ? __('Submit Payment Evidence') : __('Record Payment') }}</a>
                        @endif
                    </div>
                </header>
                <section class="fcard bill-detail-card">
                    <div class="bill-detail-top">
                        <div>
                            <h2>{{ $bill->client_name }}</h2><span
                                class="bill-status bill-status-{{ $bill->payment_status }}">{{ ucfirst($bill->payment_status) }}</span>
                        </div>
                    </div>
                    <dl class="bill-meta">
                        @unless ($isClient)
                            <div>
                                <dt>{{ __('Client') }}</dt>
                                <dd>{{ $bill->client_name }}</dd>
                            </div>
                        @endunless
                        <div>
                            <dt>{{ __('Shipment') }}</dt>
                            <dd><a
                                    href="{{ route($isClient ? 'client.shipments.show' : 'shipments.show', $bill->shipment_id) }}">{{ $bill->reference_no }}</a>
                            </dd>
                        </div>
                        <div>
                            <dt>{{ __('Billing Date') }}</dt>
                            <dd>{{ \Illuminate\Support\Carbon::parse($bill->billing_date)->translatedFormat('M d, Y') }}</dd>
                        </div>
                        <div>
                            <dt>{{ __('Due Date') }}</dt>
                            <dd>{{ $bill->due_date ? \Illuminate\Support\Carbon::parse($bill->due_date)->translatedFormat('M d, Y') : '—' }}
                                @if ($bill->due_date && $bill->due_date < now()->toDateString() && $bill->balance > 0)
                                    · Overdue
                                @endif
                            </dd>
                        </div>
                    </dl>
                    <div class="table-wrap">
                        <table class="bill-table bill-items-table">
                            <thead>
                                <tr>
                                    <th>{{ __('Charge Type') }}</th>
                                    <th>{{ __('Description') }}</th>
                                    <th>{{ __('Amount') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($items as $item)
                                    <tr>
                                        <td class="item-type">{{ __((string) ($item->charge_type)) }}</td>
                                        <td class="item-desc {{ $item->description ? '' : 'is-empty' }}">{{ $item->description ?: '—' }}</td>
                                        <td class="item-amount">@money((float) $item->amount)</td>
                                </tr>@empty<tr>
                                        <td colspan="3">{{ __('No line items recorded.') }}</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="bill-totals"><span>{{ __('Total') }}
                            <strong>@money((float) $bill->total_amount)</strong></span><span>{{ __('Verified Paid') }}
                            <strong>@money((float) $bill->amount_paid)</strong></span><span>{{ __('Outstanding') }}
                            <strong>@money(max(0, (float) $bill->balance))</strong></span></div>
                </section>
                <section class="fcard bill-payments-card">
                    <header>
                        <div>
                            <h2>{{ __('Payment History') }}</h2>
                            <p>{{ __('Only verified payments reduce the bill balance.') }}</p>
                        </div>
                        @if (auth()->user()->role === 'staff')
                            <a href="{{ route('billing.index', ['view' => 'review']) }}">{{ __('Review pending payments') }}</a>
                        @endif
                    </header>
                    <div class="table-wrap">
                        <table class="bill-table">
                            <thead>
                                <tr>
                                    <th>{{ __('Payment Date') }}</th>
                                    <th>{{ __('Amount') }}</th>
                                    <th>{{ __('Method') }}</th>
                                    <th>{{ __('Reference Number') }}</th>
                                    <th>{{ __('Evidence') }}</th>
                                    <th>{{ __('Verification Status') }}</th>
                                    @unless ($isClient)
                                        <th>{{ __('Recorded By') }}</th>
                                        <th>{{ __('Review') }}</th>
                                    @endunless
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($payments as $payment)
                                    <tr id="payment-{{ $payment->payment_id }}">
                                        <td data-label="{{ __('Payment Date') }}">{{ $payment->payment_date?->translatedFormat('M d, Y') }}</td>
                                        <td data-label="{{ __('Amount') }}">@money((float) $payment->amount)</td>
                                        <td data-label="{{ __('Method') }}">{{ $payment->payment_method ?: '—' }}</td>
                                        <td data-label="{{ __('Reference Number') }}">{{ $payment->reference_no ?: '—' }}</td>
                                        <td data-label="{{ __('Evidence') }}">
                                            @if ($payment->proof_file_path)
                                                <a href="{{ route('billing.evidence', $payment->payment_id) }}">{{ __('Download evidence') }}</a>@else<span class="bill-muted">{{ __('No file attached') }}</span>
                                            @endif
                                        </td>
                                        <td data-label="{{ __('Verification Status') }}">
                                            @if ($payment->isReversed())
                                                <span class="payment-state payment-state-rejected">{{ __('Reversed') }}</span>
                                            @elseif ($payment->verification_status === 'pending' && $payment->staff_checked_by)
                                                <span class="payment-state payment-state-pending">{{ __('Awaiting admin') }}</span>
                                            @else
                                                <span class="payment-state payment-state-{{ $payment->verification_status }}">{{ ucfirst($payment->verification_status) }}</span>
                                            @endif
                                        </td>
                                        @unless ($isClient)
                                            <td data-label="{{ __('Recorded By') }}">{{ $payment->recordedBy?->full_name ?: '—' }}</td>
                                            <td data-label="{{ __('Review') }}">
                                                @if (auth()->user()->role === 'staff' && $payment->verification_status === 'pending' && (int) $payment->recorded_by === (int) auth()->user()->user_id)
                                                    <span class="bill-muted">{{ __('Recorded by you · needs another reviewer') }}</span>
                                                @elseif (auth()->user()->role === 'staff' && $payment->verification_status === 'pending' && $payment->staff_checked_by)
                                                    <span class="bill-muted">{{ __('Checked by') }} {{ $payment->staffCheckedBy?->full_name ?: 'staff' }} · {{ __('awaiting admin') }}</span>
                                                @elseif (in_array(auth()->user()->role, ['admin', 'staff'], true) && $payment->verification_status === 'pending')
                                                    <form method="post" action="{{ route('billing.payments.review') }}"
                                                        class="bill-review-actions">@csrf<input type="hidden" name="payment_id"
                                                            value="{{ $payment->payment_id }}">@if (auth()->user()->role === 'admin' && (int) $payment->recorded_by === (int) auth()->user()->user_id
                                                                && (! $payment->staff_checked_by || (int) $payment->staff_checked_by === (int) auth()->user()->user_id))<span
                                                                class="bill-muted">{{ __('Recorded by you · needs another reviewer') }}</span>@else<button name="decision" value="verified"
                                                            class="bill-verify"
                                                            data-confirm="Verify ₱{{ number_format((float) $payment->amount, 2) }}? This reduces the bill balance.">{{ __('Verify') }}</button>@endif<button
                                                            name="decision" value="rejected" class="bill-reject"
                                                            data-confirm="Reject this payment? The bill balance will remain unchanged.">{{ __('Reject') }}</button>
                                                    </form>
                                                @elseif ($payment->verification_status === 'pending')
                                                    <span class="bill-muted">{{ __('Awaiting review') }}</span>
                                                @elseif ($payment->isReversed())
                                                    <span class="bill-muted" title="{{ $payment->reversal_reason }}">{{ __('Reversed by') }}
                                                        {{ $payment->reversedBy?->full_name ?: 'admin' }}: {{ \Illuminate\Support\Str::limit($payment->reversal_reason, 60) }}</span>
                                                @else
                                                    {{ $payment->verifiedBy?->full_name ?: __('Reviewed') }}
                                                    @if ($payment->staff_checked_by && $payment->verification_status === 'verified')
                                                        <small class="bill-muted">{{ __('Checked by') }} {{ $payment->staffCheckedBy?->full_name ?: 'staff' }}</small>
                                                    @endif
                                                    @if (auth()->user()->role === 'admin' && $payment->verification_status === 'verified')
                                                        <a class="bill-reverse-link"
                                                            href="{{ route('billing.index', ['view' => 'detail', 'id' => $bill->billing_id, 'reverse' => $payment->payment_id]) }}#reversePayment">{{ __('Reverse') }}</a>
                                                    @endif
                                                @endif
                                            </td>
                                        @endunless
                                    </tr>
                                @empty<tr>
                                        <td colspan="{{ $isClient ? 6 : 8 }}" class="bill-empty">{{ __('No payments recorded.') }}</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
                @php($verifiedPayments = $payments->where('verification_status', 'verified'))
                @if (auth()->user()->role === 'admin' && $verifiedPayments->isNotEmpty())
                    @php($reverseId = (int) request()->query('reverse'))
                    <details class="fcard bill-reverse-panel" id="reversePayment" @if ($reverseId || $errors->has('reason') || $errors->has('confirm')) open @endif>
                        <summary>{{ __('Reverse a verified payment') }}</summary>
                        <p>{{ __('Use this when a verified payment turns out to be wrong, for example a bounced check or a wrong amount. The payment stops counting toward this bill and the reason is saved in its history.') }}</p>
                        <form method="post" action="{{ route('billing.payments.reverse') }}">@csrf
                            <label><span>{{ __('Payment') }}</span>
                                <select name="payment_id" required>
                                    @foreach ($verifiedPayments as $vp)
                                        <option value="{{ $vp->payment_id }}" @selected((int) old('payment_id', $reverseId) === (int) $vp->payment_id)>
                                            {{ $vp->payment_date?->translatedFormat('M d, Y') }} · @money((float) $vp->amount) ·
                                            {{ $vp->payment_method ?: __('Payment') }}{{ $vp->reference_no ? ' · Ref ' . $vp->reference_no : '' }}</option>
                                    @endforeach
                                </select></label>
                            <label><span>{{ __('Reason') }} <small>{{ __('(saved in history)') }}</small></span>
                                <textarea name="reason" minlength="5" maxlength="255" required
                                    placeholder="{{ __('e.g. Check bounced, amount entered wrong') }}">{{ old('reason') }}</textarea></label>
                            <div class="bill-reverse-foot"><label class="bill-reverse-confirm"><input type="checkbox" name="confirm" value="1" required>
                                <span>{{ __('I understand the bill\'s outstanding balance goes back up by this payment\'s amount.') }}</span></label>
                            <button class="btn btn-secondary bill-reject" type="submit">{{ __('Reverse payment') }}</button></div>
                        </form>
                    </details>
                @endif
            @else
                <header class="page-head">
                    <div>
                        <h1>{{ $view === 'submit' ? __('Submit Payment Evidence') : __('Record Payment') }}</h1>
                        <p class="sub">{{ $bill->billing_no }} · {{ $bill->reference_no }}</p>
                    </div>
                </header>
                <section class="fcard bill-summary-strip">
                    <div><span>{{ __('Client') }}</span><strong>{{ $bill->client_name }}</strong></div>
                    <div><span>{{ __('Shipment') }}</span><strong>{{ $bill->reference_no }}</strong></div>
                    <div><span>{{ __('Outstanding Balance') }}</span><strong>@money(max(0, (float) $bill->balance))</strong></div>
                </section>
                <form method="post" action="{{ route('billing.payments.store') }}" enctype="multipart/form-data"
                    class="fcard bill-form">@csrf<input type="hidden" name="billing_id" value="{{ $bill->billing_id }}">
                    <h2>{{ __('Payment Information') }}</h2>
                    <div class="bill-form-grid"><label>{{ __('Amount (PHP)') }} *<input name="amount" type="number" min="0.01"
                                max="{{ number_format(max(0, (float) $bill->balance), 2, '.', '') }}" step="0.01"
                                value="{{ old('amount') }}" required></label><label>{{ __('Payment Date *') }}<input name="payment_date"
                                type="date" max="{{ now()->toDateString() }}"
                                value="{{ old('payment_date', now()->toDateString()) }}" required></label><label>{{ __('Payment Method *') }}<select
                                name="payment_method" required>
                                <option value="">{{ __('Choose method') }}</option>
                                @foreach (['Bank transfer', 'Cash', 'Check', 'E-wallet', 'Other'] as $method)
                                    <option @selected(old('payment_method') === $method)>{{ $method }}</option>
                                @endforeach
                            </select></label><label>{{ __('Reference Number (optional)') }}<input name="reference_no" maxlength="60"
                                value="{{ old('reference_no') }}"></label><label class="bill-file-field">{{ __('Receipt or scanned check *') }}<input name="evidence" type="file"
                                accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required><small>{{ __('PDF, JPG, or PNG · maximum 10 MB. Evidence is required for review.') }}</small></label></div>
                    <footer><a class="btn btn-secondary"
                            href="{{ route('billing.index', ['view' => 'detail', 'id' => $bill->billing_id]) }}">{{ __('Cancel') }}</a><button
                            class="btn btn-primary" type="submit">{{ $isClient ? __('Submit Payment Evidence') : __('Save Payment') }}</button>
                    </footer>
                </form>
            @endif
        @endif
    </div>
</x-app-layout>
