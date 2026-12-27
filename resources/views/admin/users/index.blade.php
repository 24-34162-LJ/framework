{{--
    FILE PURPOSE
    File   : resources/views/admin/users/index.blade.php
    Feature: Admin - User management
    Purpose: Admin user management page.
--}}

<x-app-layout title="{{ __('User Management') }}" active="users" :breadcrumbs="[['Dashboard', route('admin.dashboard')], ['User Management', null]]">
    @push('styles')
        <link href="{{ asset('assets/css/staff.css') }}?v=11" rel="stylesheet">
        {{-- page frame (breadcrumb bar, page head) lives in shipments.css for every standard-layout page --}}
        <link href="{{ asset('assets/css/shipments.css') }}?v=14" rel="stylesheet">
        <link href="{{ asset('assets/css/admin.css') }}?v=11" rel="stylesheet">
        <link href="{{ asset('assets/css/user_management.css') }}?v=21" rel="stylesheet">
    @endpush
    @push('scripts')
        <script>
            window.UM = {
                formState: @json($formState),
                total: {{ $total }}
            };
        </script>
        <script src="{{ asset('assets/js/user_management.js') }}?v=11" defer></script>
    @endpush

    <div class="user-management-page">
        @if (session('success'))
            <div class="flash flash-success" role="status">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="flash flash-error" role="alert">{{ session('error') }}</div>
        @endif
        @if (session('errors')?->getBag('default')->any())
            <div class="flash flash-error" role="alert">{{ session('errors')->getBag('default')->first() }}</div>
        @endif

        <section class="stats" aria-label="{{ __('User totals') }}">
            <article class="card stat">
                <div class="stat-head"><span>{{ __('Total Users') }}</span></div>
                <strong>{{ number_format($total) }}</strong><small>{{ $total ? $activeCount . ' active · ' . $inactiveCount . ' inactive' : __('No accounts yet') }}</small>
            </article>
            <article class="card stat">
                <div class="stat-head"><span>{{ __('Administrators') }}</span></div><strong>{{ number_format($adminCount) }}</strong>
                @unless ($total)
                    <small>{{ __('No accounts yet') }}</small>
                @endunless
            </article>
            <article class="card stat">
                <div class="stat-head"><span>{{ __('Staff Accounts') }}</span></div><strong>{{ number_format($staffCount) }}</strong>
                @unless ($total)
                    <small>{{ __('No accounts yet') }}</small>
                @endunless
            </article>
            <article class="card stat">
                <div class="stat-head"><span>{{ __('Client Accounts') }}</span></div><strong>{{ number_format($clientCount) }}</strong>
                @unless ($total)
                    <small>{{ __('No accounts yet') }}</small>
                @endunless
            </article>
        </section>



        <section class="card users-card">
            <form class="filters" method="get" action="{{ url()->current() }}" role="search" id="userFilters">
                <label class="f-search"><span>{{ __('Search users') }}</span>
                    <div class="input-icon"><span aria-hidden="true">⌕</span><input data-suggest="user" type="text" id="searchInput" name="q" value="{{ $filters['q'] }}" maxlength="100"
                            placeholder="{{ __('Search by name, email, or user ID.') }}" autocomplete="off"></div>
                </label>
                <label class="f-select"><span>{{ __('Role') }}</span><select id="roleFilter" name="role">
                        <option value="">{{ __('All Roles') }}</option>
                        <option value="admin" @selected($filters['role'] === 'admin')>{{ __('Admin') }}</option>
                        <option value="staff" @selected($filters['role'] === 'staff')>{{ __('Staff') }}</option>
                        <option value="client" @selected($filters['role'] === 'client')>{{ __('Client') }}</option>
                        <option value="driver" @selected($filters['role'] === 'driver')>{{ __('Driver') }}</option>
                    </select></label>
                <label class="f-select f-wide"><span>{{ __('Account Status') }}</span><select id="statusFilter" name="status">
                        <option value="">{{ __('All') }}</option>
                        <option value="active" @selected($filters['status'] === 'active')>{{ __('Active') }}</option>
                        <option value="inactive" @selected($filters['status'] === 'inactive')>{{ __('Inactive') }}</option>
                    </select></label>
                <button type="button" class="btn-add" id="addUserBtn">{{ __('+ Add User') }}</button>
                <button type="submit" class="sr-only">{{ __('Search') }}</button>
            </form>

            <div class="table-wrap">
                <table class="users-table" id="usersTable">
                    <thead>
                        <tr>
                            <th>{{ __('User ID') }}</th>
                            <th>{{ __('Full Name') }}</th>
                            <th>{{ __('Email Address') }}</th>
                            <th>{{ __('Role') }}</th>
                            <th>{{ __('Account Status') }}</th>
                            <th>{{ __('ID Check') }}</th>
                            <th>{{ __('Date Created') }}</th>
                            <th>{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody @if ($users->isEmpty()) hidden @endif>
                        @foreach ($users as $user)
                            @php($isSelf = (int) $user->user_id === (int) auth()->user()->user_id)
                            @php($code = 'USR-' . str_pad((string) $user->user_id, 4, '0', STR_PAD_LEFT))
                            @php($created = $user->created_at ? \Illuminate\Support\Carbon::parse($user->created_at)->translatedFormat('M d, Y') : '—')
                            <tr data-id="{{ $user->user_id }}" data-code="{{ $code }}" data-name="{{ $user->full_name }}"
                                data-email="{{ $user->email }}" data-role="{{ $user->role }}" data-status="{{ $user->status }}"
                                data-created="{{ $created }}" data-client-id="{{ $user->client_id ?? 0 }}"
                                data-phone="{{ $user->phone ?? '' }}"
                                data-client-name="{{ $user->client?->client_name ?? '' }}" data-self="{{ $isSelf ? 1 : 0 }}">
                                <td class="uid" data-label="{{ __('User ID') }}">{{ $code }}</td>
                                <td data-label="{{ __('Full Name') }}"><span>{{ $user->full_name }}@if ($user->client)
                                            <small class="sub">{{ $user->client->client_name }}</small>
                                        @endif
                                    </span>
                                </td>
                                {{-- Long emails may break only at the "@", never mid-word --}}
                                <td class="muted-cell email-cell" data-label="{{ __('Email Address') }}">
                                    {{ \Illuminate\Support\Str::before($user->email, '@') }}<wbr>{{ '@' . \Illuminate\Support\Str::after($user->email, '@') }}
                                </td>
                                <td data-label="{{ __('Role') }}"><span class="pill role-{{ $user->role }}">{{ ucfirst($user->role) }}</span></td>
                                <td data-label="{{ __('Account Status') }}"><span
                                        class="pill status-{{ $user->status }}">{{ ucfirst($user->status) }}</span></td>
                                <td data-label="{{ __('ID Check') }}">
                                    @if ($user->role !== 'client')
                                        <span class="muted-cell" aria-hidden="true">—</span><span class="sr-only">{{ __('Not needed for') }}
                                            {{ $user->role }} {{ __('accounts') }}</span>
                                    @elseif ($check = $idChecks[$user->user_id] ?? null)
                                        @php(
    $idTone = match ($check->status) {
        'verified' => 'ok',
        'rejected' => 'bad',
        'needs_review' => 'warn',
        default => $check->isStaleProcessing() ? 'warn' : 'muted'
    }
)
                                        <a class="id-pill id-{{ $idTone }}"
                                            href="{{ route('admin.identity.show', $check->verification_id) }}"
                                            title="{{ __('Open this ID check') }}">{{ __((string) ($check->statusLabel())) }}</a>
                                    @else
                                        <span class="id-pill id-none">{{ __('Not submitted') }}</span>
                                    @endif
                                </td>
                                <td class="muted-cell date-cell" data-label="{{ __('Date Created') }}">{{ $created }}</td>
                                <td data-label="{{ __('Actions') }}">
                                    <div class="row-actions">
                                        <button type="button" class="act act-view" data-do="view">{{ __('View') }}</button>
                                        <button type="button" class="act" data-do="edit">{{ __('Edit') }}</button>
                                        {{-- Less frequent, riskier actions live in the row menu so the table fits a laptop screen --}}
                                        <div class="row-more">
                                            <button type="button" class="act act-more" data-row-menu aria-haspopup="menu"
                                                aria-expanded="false" aria-label="More actions for {{ $user->full_name }}">
                                                <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor"
                                                    aria-hidden="true">
                                                    <circle cx="12" cy="5" r="1.8" />
                                                    <circle cx="12" cy="12" r="1.8" />
                                                    <circle cx="12" cy="19" r="1.8" />
                                                </svg>
                                            </button>
                                            <div class="row-menu" role="menu" hidden>
                                                <button type="button" role="menuitem" data-do="status"
                                                    @disabled($isSelf)>{{ $user->status === 'active' ? __('Deactivate account') : __('Activate account') }}
                                                    @if ($isSelf)
                                                        <small>{{ __('You can\'t change your own account') }}</small>
                                                    @endif
                                                </button>
                                                <button type="button" role="menuitem" class="row-menu-danger" data-do="delete"
                                                    @disabled($isSelf)>{{ __('Archive account') }} @if ($isSelf)
                                                        <small>{{ __('You can\'t archive your own account') }}</small>
                                                    @endif
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if ($total === 0)
                    <div class="empty-state"><span class="empty-ico" aria-hidden="true">♙</span>
                        <h3>{{ __('No user accounts yet') }}</h3>
                        <p>{{ __('Add your first user to start assigning roles and managing access to AstraTrack.') }}</p><button type="button"
                            class="btn-add js-add">{{ __('+ Add User') }}</button><small>{{ __('Choose Admin, Staff, or Client for each new account.') }}</small>
                    </div>
                @endif
                <div class="empty-state" id="emptyFilter" @if ($total === 0 || $users->isNotEmpty()) hidden @endif><span class="empty-ico" aria-hidden="true">⌕</span>
                    <h3>{{ __('No users match your filters') }}</h3>
                    <p>{{ __('Try a different name, email, or user ID, or clear your filters to see all') }} {{ $total }} {{ __('users.') }}</p><a class="act" id="clearFilters" href="{{ url()->current() }}">{{ __('Clear filters') }}</a><small>{{ __('Roles: All Roles, Admin, Staff, Client · Status: All, Active, Inactive') }}</small>
                </div>
            </div>
            <div class="table-foot"><span class="muted" id="countText">{{ trans_choice('Showing :from–:to of :count user|Showing :from–:to of :count users', $users->total(), ['from' => $users->firstItem() ?? 0, 'to' => $users->lastItem() ?? 0, 'count' => number_format($users->total())]) }}@if ($users->total() !== $total) {{ __('(:count in total)', ['count' => number_format($total)]) }}@endif</span>
                {{ $users->onEachSide(1)->links('staff.partials.pager') }}</div>
        </section>
    </div>

    <dialog id="formDialog" class="dialog" aria-labelledby="formTitle">
        <form method="post" action="{{ route('admin.users.save') }}" id="userForm" novalidate>
            @csrf
            <div class="dlg-head">
                <div>
                    <h2 id="formTitle">{{ __('Add User') }}</h2>
                    <p class="dlg-sub" id="formSub"></p>
                </div><button type="button" class="x" data-close aria-label="{{ __('Close') }}">×</button>
            </div>
            <p class="req-note" id="reqNote"></p>
            <div class="form-alert" id="formAlert" role="alert" hidden><span aria-hidden="true">!</span><span
                    id="formAlertText"></span></div>
            <input type="hidden" name="action" id="fAction" value="add"><input type="hidden" name="user_id" id="fId">
            <div class="field" data-field="full_name"><label for="fName">{{ __('Full Name *') }}</label><input type="text" name="full_name" data-suggest="user_full_name"
                    id="fName" placeholder="{{ __('Enter full name') }}" maxlength="100">
                <p class="hint" data-hint="{{ __('Use the name displayed on the user account.') }}"></p>
            </div>
            <div class="field" data-field="email"><label for="fEmail">{{ __('Email Address *') }}</label><input type="email" name="email" data-suggest="email" data-unique="user_email" data-unique-ignore="user_id"
                    id="fEmail" placeholder="name@company.example" maxlength="120">
                <p class="hint" data-hint="{{ __('Use a unique email address for this account.') }}"></p>
            </div>
            <div class="field" data-field="password"><label for="fPassword" id="pwLabel">{{ __('Password *') }}</label>
                <div class="pw-wrap"><input type="password" name="password" id="fPassword" placeholder="{{ __('Enter password') }}" maxlength="72"
                        autocomplete="new-password"><button type="button" class="pw-toggle" id="pwToggle">{{ __('Show') }}</button></div>
                <p class="hint" data-hint="{{ \App\Rules\StrongPassword::HINT }}"></p>
            </div>
            <div class="two">
                <div class="field" data-field="role"><label for="fRole">{{ __('Role *') }}</label><select name="role" id="fRole">
                        <option value="">{{ __('Select role') }}</option>
                        <option value="admin">{{ __('Admin') }}</option>
                        <option value="staff">{{ __('Staff') }}</option>
                        <option value="client">{{ __('Client') }}</option>
                        <option value="driver">{{ __('Driver') }}</option>
                    </select>
                    <p class="hint" data-hint="{{ __('Available roles: Admin, Staff, Client, Driver.') }}"></p>
                </div>
                <div class="field" data-field="status"><label for="fStatus">{{ __('Account Status *') }}</label><select name="status"
                        id="fStatus">
                        <option value="active">{{ __('Active') }}</option>
                        <option value="inactive">{{ __('Inactive') }}</option>
                    </select>
                    <p class="hint" data-hint="{{ __('Options: Active, Inactive.') }}"></p>
                </div>
            </div>
            <div class="field" data-field="client_id" id="clientRow" hidden><label for="fClient">{{ __('Client Company *') }}</label><select
                    name="client_id" id="fClient">
                    <option value="">{{ __('Select client company') }}</option>
                    @foreach ($clients as $client)
                        <option value="{{ $client->client_id }}">{{ $client->client_name }}</option>
                    @endforeach
                </select>
                <p class="hint" data-hint="{{ __('The company this client account belongs to.') }}"></p>
            </div>
            <div class="field" data-field="phone"><label for="fPhone">{{ __('Mobile Number') }}</label><input type="tel" name="phone" data-unique="user_phone" data-unique-ignore="user_id" data-unique-company="client_id"
                    id="fPhone" placeholder="09171234567" maxlength="20" inputmode="tel" autocomplete="off">
                <p class="hint" data-hint="{{ __('Optional. Used for SMS updates to client users. Blank uses the company\'s mobile number.') }}"></p>
            </div>
            <div class="dlg-foot"><button type="button" class="act" data-close>{{ __('Cancel') }}</button><button type="submit"
                    class="btn-add">{{ __('Save User') }}</button></div>
        </form>
    </dialog>

    <dialog id="viewDialog" class="dialog dialog-md" aria-labelledby="viewTitle">
        <div class="dlg-head">
            <div>
                <h2 id="viewTitle">{{ __('User Details') }}</h2>
                <p class="dlg-sub">{{ __('Review identity, role, and current account access.') }}</p>
            </div><button type="button" class="x" data-close aria-label="{{ __('Close') }}">×</button>
        </div>
        <div class="who"><span class="who-avatar" id="vAvatar"></span>
            <div>
                <h3 id="vName"></h3>
                <p id="vEmail"></p>
                <div class="pills" id="vPills"></div>
            </div>
        </div>
        <dl class="kv">
            <div>
                <dt>{{ __('User ID') }}</dt>
                <dd id="vCode"></dd>
            </div>
            <div>
                <dt>{{ __('Date Created') }}</dt>
                <dd id="vCreated"></dd>
            </div>
            <div>
                <dt>{{ __('Role') }}</dt>
                <dd id="vRole"></dd>
            </div>
            <div>
                <dt>{{ __('Account Status') }}</dt>
                <dd id="vStatus"></dd>
            </div>
        </dl>
        <div class="acct-box">
            <h4>{{ __('Account management') }}</h4>
            <p>{{ __('Admins can edit details, assign roles, or deactivate access. Deactivation retains shipment, billing, and transaction history.') }}
            </p>
            <div class="acct-actions"><button type="button" class="btn-add" id="vEdit">{{ __('Edit User') }}</button><button type="button"
                    class="act act-lg" id="vToggle">{{ __('Deactivate') }}</button><button type="button" class="act act-lg act-danger"
                    id="vDelete">{{ __('Archive') }}</button></div>
        </div>
        <div class="dlg-foot"><button type="button" class="act" data-close>{{ __('Close') }}</button></div>
    </dialog>

    <dialog id="confirmDialog" class="dialog dialog-sm" aria-labelledby="cTitle">
        <form method="post" action="{{ route('admin.users.save') }}" id="confirmForm">
            @csrf
            <div class="dlg-head">
                <div>
                    <h2 id="cTitle"></h2>
                    <p class="dlg-sub" id="cSub"></p>
                </div><button type="button" class="x" data-close aria-label="{{ __('Close') }}">×</button>
            </div>
            <input type="hidden" name="action" id="cAction"><input type="hidden" name="user_id" id="cId">
            <div class="user-card"><strong id="cName"></strong>
                <p id="cMeta"></p>
                <div class="pills" id="cPills"></div>
            </div>
            <div class="alert-box" id="cAlert"><span aria-hidden="true">!</span><span id="cAlertText"></span></div>
            <p class="c-body" id="cBody"></p>
            <div class="field" id="cConfirmRow" hidden><label for="cConfirm">{{ __('Type') }} <b>{{ __('ARCHIVE') }}</b> {{ __('to confirm') }}</label><input type="text"
                    name="confirm_text" id="cConfirm" autocomplete="off" placeholder="{{ __('ARCHIVE') }}"></div>
            <div class="dlg-foot"><button type="button" class="act" data-close>{{ __('Cancel') }}</button><button type="submit"
                    class="btn-add btn-danger" id="cSubmit"></button></div>
        </form>
    </dialog>
</x-app-layout>
