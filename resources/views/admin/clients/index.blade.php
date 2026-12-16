{{--
    FILE PURPOSE
    File   : resources/views/admin/clients/index.blade.php
    Feature: Admin - Client management
    Purpose: Admin client management page (list + add/edit form).
--}}

<x-app-layout :title="$client?->client_name ?? 'Client Management'" active="clients">
    @push('styles')
        <link href="{{ asset('assets/css/staff.css') }}?v=11" rel="stylesheet">
        <link href="{{ asset('assets/css/shipments.css') }}?v=11" rel="stylesheet">
        <link href="{{ asset('assets/css/client_management.css') }}?v=17" rel="stylesheet">
    @endpush
    @push('scripts')
        <script src="{{ asset('assets/js/client_management.js') }}?v=4" defer></script>
    @endpush

    @php($validationErrors = session('errors')?->getBag('default'))
    <div class="page cm-page">
        @if (session('success'))
            <div class="cm-flash cm-flash-success" role="status">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="cm-flash cm-flash-error" role="alert">{{ session('error') }}</div>
        @endif
        @if ($validationErrors?->any())
            <div class="cm-flash cm-flash-error" role="alert">{{ $validationErrors->first() }}</div>
        @endif

        @if (!$client)
            <header class="page-head cm-head">
                <div>
                    <h1>{{ __('Client Management') }}</h1>
                </div>
                @if (auth()->user()->role === 'admin')
                    <a class="btn btn-primary cm-add" href="{{ route('admin.clients', ['add' => 1]) }}">{{ __('＋ Add Client') }}</a>
                @endif
            </header>

            <section class="cm-stats" aria-label="{{ __('Client totals') }}">
                <article class="fcard cm-stat">
                    <span>{{ __('Total Clients') }}</span>
                    <strong>{{ number_format($stats['total']) }}</strong>
                </article>
                <article class="fcard cm-stat">
                    <span>{{ __('Active Clients') }}</span>
                    <strong>{{ number_format($stats['active']) }}</strong>
                    <small>{{ __('Available for new shipments') }}</small>
                </article>
                <article class="fcard cm-stat">
                    <span>{{ __('Inactive Clients') }}</span>
                    <strong>{{ number_format($stats['inactive']) }}</strong>
                    <small>{{ __('Historical records preserved') }}</small>
                </article>
            </section>

            <section class="fcard cm-list-card">
                <form class="cm-filters" method="get" action="{{ route('admin.clients') }}">
                    <label class="cm-search">
                        <span class="sr-only">{{ __('Search clients') }}</span>
                        <input data-suggest="client" name="q" value="{{ $search }}" placeholder="{{ __('Search company, contact, email, or phone') }}">
                    </label>
                    <label class="sr-only" for="clientStatusFilter">{{ __('Filter by client status') }}</label>
                    <select name="status" id="clientStatusFilter">
                        <option value="">{{ __('All statuses') }}</option>
                        <option value="active" @selected($statusFilter === 'active')>{{ __('Active') }}</option>
                        <option value="inactive" @selected($statusFilter === 'inactive')>{{ __('Inactive') }}</option>
                    </select>
                    <button class="btn btn-secondary" type="submit">{{ __('Search') }}</button>
                </form>
                <div class="table-wrap cm-table-wrap">
                    <table class="cm-table">
                        {{-- the Phone column only shows when a client on this page has a phone --}}
                        @php($showPhone = collect($clientList->items())->contains(fn ($c) => filled($c->phone)))
                        <thead>
                            <tr>
                                <th>{{ __('Client ID') }}</th>
                                <th>{{ __('Company Name') }}</th>
                                <th>{{ __('Contact Person') }}</th>
                                <th>{{ __('Email') }}</th>
                                @if ($showPhone)<th>{{ __('Phone') }}</th>@endif
                                <th>{{ __('Active Shipments') }}</th>
                                <th>{{ __('Status') }}</th>
                                <th>{{ __('Actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($clientList as $row)
                                @php($code = 'CL-' . str_pad((string) $row->client_id, 4, '0', STR_PAD_LEFT))
                                <tr>
                                    <td data-label="{{ __('Client ID') }}">{{ $code }}</td>
                                    <td class="cm-company-cell" data-label="{{ __('Company Name') }}">
                                        <a class="cm-company"
                                            href="{{ route('admin.clients', ['id' => $row->client_id]) }}">{{ $row->client_name }}</a>
                                    </td>
                                    <td data-label="{{ __('Contact Person') }}">{{ $row->contact_person ?: '—' }}</td>
                                    <td data-label="{{ __('Email') }}">{{ $row->email ?: '—' }}</td>
                                    @if ($showPhone)<td data-label="{{ __('Phone') }}">{{ $row->phone ?: '—' }}</td>@endif
                                    <td data-label="{{ __('Active Shipments') }}">{{ number_format($row->active_shipments) }}</td>
                                    <td data-label="{{ __('Status') }}">
                                        <span class="cm-status cm-status-{{ $row->status }}">{{ ucfirst($row->status) }}</span>
                                    </td>
                                    <td data-label="{{ __('Actions') }}">
                                        <div class="cm-actions">
                                            <a class="cm-btn cm-btn-view"
                                                href="{{ route('admin.clients', ['id' => $row->client_id]) }}">{{ __('View') }}</a>
                                            @if (auth()->user()->role === 'admin')
                                                <a class="cm-btn"
                                                    href="{{ route('admin.clients', ['id' => $row->client_id, 'edit' => 1]) }}">{{ __('Edit') }}</a>
                                                {{-- Deactivate/Activate sits in a "More" menu so the red button doesn't compete with View/Edit on every row --}}
                                                <details class="cm-more">
                                                    <summary class="cm-btn" aria-label="{{ __('More actions for :name', ['name' => $row->client_name]) }}">{{ __('More') }}</summary>
                                                    <div class="cm-more-menu">
                                                <form method="post" action="{{ route('admin.clients.save') }}">@csrf
                                                    <input type="hidden" name="action" value="set_status">
                                                    <input type="hidden" name="client_id" value="{{ $row->client_id }}">
                                                    <input type="hidden" name="return_tab" value="overview">
                                                    <input type="hidden" name="status"
                                                        value="{{ $row->status === 'active' ? 'inactive' : 'active' }}">
                                                    <button type="submit"
                                                        class="cm-btn {{ $row->status === 'active' ? 'cm-btn-danger' : 'cm-btn-success' }}"
                                                        data-confirm="{{ $row->status === 'active' ? __('Deactivate') : __('Reactivate') }} {{ $row->client_name }}? Linked records will be retained.">{{ $row->status === 'active' ? __('Deactivate') : __('Activate') }}</button>
                                                </form>
                                                    </div>
                                                </details>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td class="cm-empty" colspan="{{ $showPhone ? 8 : 7 }}">
                                        <strong>{{ $search || $statusFilter ? __('No matching clients') : __('No client companies yet') }}</strong>
                                        <span>{{ $search || $statusFilter ? __('Try changing your search or status filter.') : __('Add a company to organize client accounts and shipments.') }}</span>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <footer class="cm-table-foot">
                    <span>{{ __('Showing') }} {{ $clientList->firstItem() ?? 0 }}–{{ $clientList->lastItem() ?? 0 }} {{ __('of') }} {{ $clientList->total() }}
                        {{ __('client') }}{{ $clientList->total() === 1 ? '' : 's' }}</span>
                    <nav class="cm-pager" aria-label="{{ __('Client pages') }}">
                        @if ($clientList->onFirstPage() === false)
                            <a href="{{ $clientList->previousPageUrl() }}">{{ __('Previous') }}</a>
                            @endif @foreach ($clientList->getUrlRange(max(1, $clientList->currentPage() - 2), min($clientList->lastPage(), $clientList->currentPage() + 2)) as $page => $url)
                                <a class="{{ $page === $clientList->currentPage() ? 'current' : '' }}" href="{{ $url }}"
                                    @if ($page === $clientList->currentPage()) aria-current="page" @endif>{{ $page }}</a>
                                @endforeach @if ($clientList->hasMorePages())
                                    <a href="{{ $clientList->nextPageUrl() }}">{{ __('Next') }}</a>
                                @endif
                    </nav>
                </footer>
            </section>
            <p class="cm-footnote">{{ __('Client accounts are managed in User Management.') }}</p>
        @else
            @php($code = 'CL-' . str_pad((string) $client->client_id, 4, '0', STR_PAD_LEFT))
            <header class="cm-profile-head">
                <div class="cm-avatar">{{ mb_strtoupper(mb_substr($client->client_name, 0, 1)) }}</div>
                <div class="cm-profile-title">
                    <h1>{{ $client->client_name }}</h1>
                    <div>
                        <span>{{ __('Client ID') }}: {{ $code }}</span>
                        <span class="cm-status cm-status-{{ $client->status }}">{{ ucfirst($client->status) }}</span>
                    </div>
                </div>
                @if (auth()->user()->role === 'admin')
                    <div class="cm-head-actions">
                        <a class="btn btn-primary"
                            href="{{ route('admin.clients', ['id' => $client->client_id, 'tab' => $tab, 'edit' => 1]) }}">{{ __('Edit Client') }}</a>
                    </div>
                @endif
            </header>
            {{-- The Back button shares the tab row, on its right edge --}}
            <div class="cm-tabs-row">
            <nav class="cm-tabs" aria-label="{{ __('Client profile sections') }}">
                <a class="{{ $tab === 'overview' ? 'active' : '' }}"
                    href="{{ route('admin.clients', ['id' => $client->client_id, 'tab' => 'overview']) }}">{{ __('Overview') }}</a>
                <a class="{{ $tab === 'accounts' ? 'active' : '' }}"
                    href="{{ route('admin.clients', ['id' => $client->client_id, 'tab' => 'accounts']) }}">{{ __('Client Accounts') }}</a>
                <a class="{{ $tab === 'shipments' ? 'active' : '' }}"
                    href="{{ route('admin.clients', ['id' => $client->client_id, 'tab' => 'shipments']) }}">{{ __('Shipments') }}</a>
            </nav>
                <a class="cm-back" href="{{ route('admin.clients') }}">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"
                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
                    {{ __('Back to Client Management') }}
                </a>
            </div>

            @if ($tab === 'overview')
                <section class="cm-stats cm-profile-stats">
                    <article class="fcard cm-stat">
                        <span>{{ __('Linked Client Accounts') }}</span>
                        <strong>{{ number_format($accountCount) }}</strong>
                        <small>{{ __('Company-linked user accounts') }}</small>
                    </article>
                    <article class="fcard cm-stat">
                        <span>{{ __('Active Shipments') }}</span>
                        <strong>{{ number_format($activeShipments) }}</strong>
                    </article>
                    <article class="fcard cm-stat">
                        <span>{{ __('Completed Shipments') }}</span>
                        <strong>{{ number_format($completedShipments) }}</strong>
                    </article>
                </section>
                <section class="fcard cm-info-card">
                    <h2>{{ __('Company Information') }}</h2>
                    <dl class="cm-info-grid">
                        <div>
                            <dt>{{ __('Contact Person') }}</dt>
                            <dd>{{ $client->contact_person ?: '—' }}</dd>
                        </div>
                        <div>
                            <dt>{{ __('Email') }}</dt>
                            <dd>{{ $client->email ?: '—' }}</dd>
                        </div>
                        <div>
                            <dt>{{ __('Phone') }}</dt>
                            <dd>{{ $client->phone ?: '—' }}</dd>
                        </div>
                        <div>
                            <dt>{{ __('Address') }}</dt>
                            <dd>{{ $client->address ?: '—' }}</dd>
                        </div>
                        <div>
                            <dt>{{ __('TIN') }}</dt>
                            <dd>{{ $client->tin ?: '—' }}</dd>
                        </div>
                        <div>
                            <dt>{{ __('Date Added') }}</dt>
                            <dd>{{ $client->created_at ? \Illuminate\Support\Carbon::parse($client->created_at)->translatedFormat('M d, Y') : '—' }}
                            </dd>
                        </div>
                    </dl>
                </section>
            @elseif ($tab === 'accounts')
                <section class="fcard cm-record-card">
                    <header>
                        <div>
                            <h2>{{ __('Linked Client Accounts') }}</h2>
                            <p>{{ $accountCount }} {{ __('account') }}{{ $accountCount === 1 ? '' : 's' }} {{ __('linked to') }} {{ $client->client_name }}.</p>
                        </div>
                        @if (auth()->user()->role === 'admin')
                            <a class="btn btn-secondary" href="{{ route('admin.users') }}">{{ __('Manage Accounts in User Management') }}</a>
                        @endif
                    </header>
                    <div class="table-wrap">
                        <table class="cm-table">
                            <thead>
                                <tr>
                                    <th>{{ __('Account Name') }}</th>
                                    <th>{{ __('Email') }}</th>
                                    <th>{{ __('Account Status') }}</th>
                                    <th>{{ __('Date Added') }}</th>
                                    <th>{{ __('Actions · Admin') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($accounts as $account)
                                    <tr>
                                        <td>{{ $account->full_name }}</td>
                                        <td>{{ $account->email }}</td>
                                        <td>
                                            <span
                                                class="cm-status cm-status-{{ $account->status }}">{{ ucfirst($account->status) }}</span>
                                        </td>
                                        <td>{{ $account->created_at ? \Illuminate\Support\Carbon::parse($account->created_at)->translatedFormat('M d, Y') : '—' }}
                                        </td>
                                        <td>
                                            @if (auth()->user()->role === 'admin')
                                                <a href="{{ route('admin.users') }}">{{ __('Manage account') }}</a>
                                            @else
                                                <span class="cm-muted">{{ __('Read-only') }}</span>
                                            @endif
                                        </td>
                                </tr>@empty
                                    <tr>
                                        <td colspan="5" class="cm-empty">
                                            <strong>{{ __('No client accounts linked yet') }}</strong>
                                            <span>{{ __('An administrator can link accounts in User Management.') }}</span>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
            @else
                <section class="fcard cm-record-card">
                    <header>
                        <div>
                            <h2>{{ __('Company Shipments') }}</h2>
                            <p>{{ $code }} · {{ $client->client_name }} {{ __('only') }}</p>
                        </div>
                    </header>
                    <form class="cm-filters cm-shipment-filter" method="get" action="{{ route('admin.clients') }}">
                        <input type="hidden" name="id" value="{{ $client->client_id }}">
                        <input type="hidden" name="tab" value="shipments">
                        <label class="cm-search">
                            <span class="sr-only">{{ __('Search this company\'s shipments') }}</span>
                            <input data-suggest="shipment" data-suggest-client="{{ $client?->client_id }}" name="sq" value="{{ $shipmentSearch }}"
                                placeholder="Search this company's shipments by reference">
                        </label>
                        <label class="sr-only" for="shipmentStatus">{{ __('Filter shipment status') }}</label>
                        <select id="shipmentStatus" name="ss">
                            <option value="">{{ __('All statuses') }}</option>
                            @foreach ($stages as $stage)
                                <option value="{{ $stage->stage_name }}" @selected($shipmentStatus === $stage->stage_name)>{{ __((string) ($stage->stage_name)) }}</option>
                            @endforeach
                        </select>
                        <button class="btn btn-secondary" type="submit">{{ __('Search') }}</button>
                    </form>
                    <div class="table-wrap">
                        <table class="cm-table">
                            <thead>
                                <tr>
                                    <th>{{ __('Shipment Reference') }}</th>
                                    <th>{{ __('Created Date') }}</th>
                                    <th>{{ __('Type') }}</th>
                                    <th>{{ __('Mode') }}</th>
                                    <th>{{ __('Current Status') }}</th>
                                    <th>{{ __('Last Updated') }}</th>
                                    <th>{{ __('Action') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($shipmentRows as $shipment)
                                    @php(
    $badgeClass = match (mb_strtolower((string) ($shipment->stage?->stage_group ?? ''))) {
        'delivered' => 'green',
        'customs processing' => 'blue',
        'in transit' => 'teal',
        'pending documents' => 'amber',
        default => 'blue'
    }
)
                                    <tr>
                                        <td>
                                            <a class="cm-company"
                                                href="{{ route('shipments.show', $shipment->shipment_id) }}">{{ $shipment->reference_no }}</a>
                                            @if ($shipment->archived_at)
                                                <small class="cm-muted">{{ __('Archived') }} {{ $shipment->archived_at->translatedFormat('M d, Y') }}</small>
                                            @endif
                                        </td>
                                        <td>{{ $shipment->created_at?->translatedFormat('M d, Y') ?? '—' }}</td>
                                        <td>{{ ucfirst((string) $shipment->transaction_type) }}</td>
                                        <td>{{ ucfirst((string) $shipment->mode) }}</td>
                                        <td>
                                            <span class="badge badge-{{ $badgeClass }}">{{ __((string) ($shipment->current_status)) }}</span>
                                        </td>
                                        <td>{{ $shipment->status_updates_max_updated_at ? \Illuminate\Support\Carbon::parse($shipment->status_updates_max_updated_at)->translatedFormat('M d, Y · g:i A') : $shipment->created_at?->translatedFormat('M d, Y · g:i A') ?? '—' }}
                                        </td>
                                        <td>
                                            <a href="{{ route('shipments.show', $shipment->shipment_id) }}">{{ __('View') }}</a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="cm-empty">
                                            <strong>{{ __('No shipments linked yet') }}</strong>
                                            <span>{{ __('Shipments linked to this company will appear here.') }}</span>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <footer class="cm-table-foot">
                        <span>{{ __('Showing') }} {{ $shipmentRows->firstItem() ?? 0 }}–{{ $shipmentRows->lastItem() ?? 0 }} {{ __('of') }}
                            {{ $shipmentRows->total() }} {{ __('shipment') }}{{ $shipmentRows->total() === 1 ? '' : 's' }}</span>
                        <nav class="cm-pager" aria-label="{{ __('Shipment pages') }}">
                            @if ($shipmentRows->onFirstPage() === false)
                                <a href="{{ $shipmentRows->previousPageUrl() }}">{{ __('Previous') }}</a>
                                @endif @if ($shipmentRows->hasMorePages())
                                    <a href="{{ $shipmentRows->nextPageUrl() }}">{{ __('Next') }}</a>
                                @endif
                        </nav>
                    </footer>
                </section>
                <p class="cm-footnote">{{ __('Only this company\'s shipments are shown. Shipment history remains available if the client becomes inactive.') }}</p>
            @endif
        @endif
    </div>

    @if ($showForm)
        <dialog class="cm-dialog" id="clientDialog" open>
            <form method="post" action="{{ route('admin.clients.save') }}" class="cm-dialog-form">@csrf
                <input type="hidden" name="action" value="save_client">
                <input type="hidden" name="client_id" value="{{ $client?->client_id ?? '' }}">
                <input type="hidden" name="return_tab" value="{{ $tab }}">
                <header>
                    <div>
                        <h2>{{ $client ? __('Edit Client') : __('Add Client') }}</h2>
                        <p>{{ $client ? __('Update company details for ') . $client->client_name . ' · ' . $code : __('Create a company record to organize contacts and shipments.') }}
                        </p>
                    </div>
                    <a href="{{ $client ? route('admin.clients', ['id' => $client->client_id, 'tab' => $tab]) : route('admin.clients') }}"
                        aria-label="{{ __('Close') }}">×</a>
                </header>
                <div class="cm-dialog-grid">
                    <label>{{ __('Company Name *') }}
                        <input name="client_name" data-unique="client_name" data-unique-ignore="client_id" required maxlength="150" value="{{ $formValues['client_name'] ?? '' }}"
                            placeholder="{{ __('Enter company name') }}">
                        @if ($validationErrors?->has('client_name'))
                            <small class="cm-validation">{{ $validationErrors->first('client_name') }}</small>
                        @endif
                    </label>
                    <label>{{ __('Contact Person') }}
                        <input name="contact_person" data-suggest="contact_person" maxlength="100" value="{{ $formValues['contact_person'] ?? '' }}">
                    </label>
                    <label>{{ __('Email') }}
                        <input name="email" type="email" data-suggest="email" data-unique="client_email" data-unique-ignore="client_id" maxlength="120" value="{{ $formValues['email'] ?? '' }}">
                        @if ($validationErrors?->has('email'))
                            <small class="cm-validation">{{ $validationErrors->first('email') }}</small>
                        @endif
                    </label>
                    <label>{{ __('Phone') }}
                        <input type="tel" name="phone" data-unique="client_phone" data-unique-ignore="client_id" maxlength="30" value="{{ $formValues['phone'] ?? '' }}" aria-describedby="cmPhoneHint">
                        <small id="cmPhoneHint" class="cm-field-hint">{{ __('Use a mobile number (09XX…) to receive SMS updates.') }}</small>
                    </label>
                    <label>{{ __('Address') }}
                        <input name="address" data-suggest="client_address" maxlength="255" value="{{ $formValues['address'] ?? '' }}">
                    </label>
                    <label>{{ __('TIN') }}
                        <input name="tin" data-unique="client_tin" data-unique-ignore="client_id" maxlength="30" value="{{ $formValues['tin'] ?? '' }}">
                    </label>
                    @if ($client)
                        <label>{{ __('Status') }}
                            <select name="status">
                                <option value="active" @selected(($formValues['status'] ?? $client->status) === 'active')>{{ __('Active') }}</option>
                                <option value="inactive" @selected(($formValues['status'] ?? $client->status) === 'inactive')>{{ __('Inactive') }}</option>
                            </select>
                        </label>
                    @else
                        <input type="hidden" name="status" value="active">
                    @endif
                </div>
                <footer>
                    <a class="btn btn-secondary"
                        href="{{ $client ? route('admin.clients', ['id' => $client->client_id, 'tab' => $tab]) : route('admin.clients') }}">{{ __('Cancel') }}</a>
                    <button class="btn btn-primary" type="submit">{{ $client ? __('Save Changes') : __('Save Client') }}</button>
                </footer>
            </form>
        </dialog>
    @endif
</x-app-layout>
