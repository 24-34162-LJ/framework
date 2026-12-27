{{--
    FILE PURPOSE
    File   : resources/views/components/app-layout.blade.php
    Feature: Core
    Purpose: Main page layout used by every app page (head, sidebar, header, content).
--}}

@props([
    'title' => 'AstraTrack',
    'active' => '',
    'breadcrumbs' => [],
    'searchAction' => null,
    'searchPlaceholder' => 'Search',
    'legacyDashboard' => false,
    'description' => '',
    'profileHeader' => false,
    'plainLayout' => false,
    'showNotifications' => true,
])

@php
    $breadcrumbs = $breadcrumbs ?: [['Dashboard', '/dashboard.php'], [$title, null]];
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-pwa-head />
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="csrf" content="{{ csrf_token() }}">
    <meta name="suggest-url" content="{{ route('search.suggestions', [], false) }}">
    <title>{{ __($title) }} | AstraTrack</title>
    <x-js-i18n />
    <script>
        // scroll reveal (assets/js/app_reveal.js): marks the page so the script can fade in cards below the fold;
        // if the reveal never starts, everything shows after 3s. Off under reduced motion.
        (function() {
            var html = document.documentElement;
            if (!('IntersectionObserver' in window) || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            html.classList.add('reveal-app');
            // the opening pop-in (CSS below) plays once; after that, cards a live refresh swaps in just appear
            setTimeout(function() { html.classList.add('app-settled'); }, 1200);
            setTimeout(function() {
                if (!window.__appReveal) html.classList.remove('reveal-app');
            }, 3000);
        })();
    </script>
    <style>
        /* Only cards the reveal script has picked up (.rv) are hidden: before it runs, everything shows,
           so a slow network never leaves a blank page waiting for JS (UI/UX audit Task 8, LCP). */
        .reveal-app .rv:not(.is-in) {
            opacity: 0;
        }

        /* Opening pop-in for the cards on screen when a page opens: pure CSS, so it starts at the first
           paint and never waits for a script (a slow phone still sees the page at once, just settling in).
           Outer cards only; it plays once (.app-settled stops it before live refreshes). Off under reduced
           motion, because the head script then never sets .reveal-app. Cards below the fold pop in on
           scroll through app_reveal.js. */
        @keyframes app-in {
            from {
                opacity: 0;
                transform: translateY(10px);
            }
        }

        html.reveal-app:not(.app-settled) #mainContent :is(.card, .fcard, .stat, .cm-stat, .edit-card, .review-card, .start-card, .profile-card, .user-card, .users-card, .cm-record-card, .empty-state, .track):not(:is(.card, .fcard, .stat, .cm-stat, .edit-card, .review-card, .start-card, .profile-card, .user-card, .users-card, .cm-record-card, .empty-state, .track, dialog) *) {
            animation: app-in 350ms cubic-bezier(.16, 1, .3, 1) both;
        }

        html.reveal-app:not(.app-settled) #mainContent :is(.card, .fcard, .stat, .cm-stat, .edit-card, .review-card, .start-card, .profile-card, .user-card, .users-card, .cm-record-card, .empty-state, .track):nth-child(2) { animation-delay: 40ms; }
        html.reveal-app:not(.app-settled) #mainContent :is(.card, .fcard, .stat, .cm-stat, .edit-card, .review-card, .start-card, .profile-card, .user-card, .users-card, .cm-record-card, .empty-state, .track):nth-child(3) { animation-delay: 80ms; }
        html.reveal-app:not(.app-settled) #mainContent :is(.card, .fcard, .stat, .cm-stat, .edit-card, .review-card, .start-card, .profile-card, .user-card, .users-card, .cm-record-card, .empty-state, .track):nth-child(4) { animation-delay: 120ms; }
        html.reveal-app:not(.app-settled) #mainContent :is(.card, .fcard, .stat, .cm-stat, .edit-card, .review-card, .start-card, .profile-card, .user-card, .users-card, .cm-record-card, .empty-state, .track):nth-child(n+5) { animation-delay: 160ms; }
    </style>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fira+Sans:wght@400;500;600;700&family=Fira+Code:wght@400;500&display=swap" rel="stylesheet">
    <link href="{{ asset('assets/css/theme.css') }}?v=11" rel="stylesheet">
    @stack('styles')
    <link href="{{ asset('assets/css/fonts.css') }}?v=2" rel="stylesheet">
    <link href="{{ asset('assets/css/navbar.css') }}?v=14" rel="stylesheet">
    <link href="{{ asset('assets/css/notifications.css') }}?v=9" rel="stylesheet">
    <link href="{{ asset('assets/css/sidebar.css') }}?v=21" rel="stylesheet">
    <link href="{{ asset('assets/css/search_suggest.css') }}?v=1" rel="stylesheet">
    <link href="{{ asset('assets/css/phone_input.css') }}?v=1" rel="stylesheet">
    <link href="{{ asset('assets/css/client_picker.css') }}?v=4" rel="stylesheet">
    <link href="{{ asset('assets/css/mobile.css') }}?v=23" rel="stylesheet">
    @auth<meta name="form-suggest-url" content="{{ route('form.suggestions') }}"><meta name="form-check-url" content="{{ route('form.check') }}">@endauth
    {{-- in <head> so it runs before every deferred page script that polls (delivery map, shipment pages) --}}
    <script src="{{ asset('assets/js/live_poll.js') }}?v=1" defer></script>
</head>

<body class="fig">
    <a class="skip-link" href="#mainContent">{{ __('Skip to main content') }}</a>
    <div class="layout">
        <x-sidebar :active="$active" />

        @if ($legacyDashboard)
            <main class="main" id="mainContent" tabindex="-1">
                <x-page-header :title="$title" :description="$description" :search-action="$searchAction" :search-placeholder="$searchPlaceholder" :show-notifications="$showNotifications" legacy-dashboard />
                {{ $slot }}
                <x-currency-note />
            </main>
        @elseif ($profileHeader)
            <main class="main profile-main" id="mainContent" tabindex="-1">
                <x-page-header :title="$title" :description="$description" :show-notifications="$showNotifications" profile-header />
                {{ $slot }}
                <x-currency-note />
            </main>
        @elseif ($plainLayout)
            <main class="main" id="mainContent" tabindex="-1">
                {{ $slot }}
                <x-currency-note />
            </main>
        @else
            <div class="fig-main">
                <x-page-header :title="$title" :breadcrumbs="$breadcrumbs" :search-action="$searchAction" :search-placeholder="$searchPlaceholder" />
                <main class="content-area" id="mainContent" tabindex="-1">
                    {{ $slot }}
                    <x-currency-note />
                </main>
            </div>
        @endif
    </div>
    <script src="{{ asset('assets/js/sidebar.js') }}?v=5" defer></script>
    <script src="{{ asset('assets/js/busy_forms.js') }}?v=1" defer></script>
    <script src="{{ asset('assets/js/nav_progress.js') }}?v=2" defer></script>
    <script src="{{ asset('assets/js/notifications.js') }}" defer></script>
    <script src="{{ asset('assets/js/list_tools.js') }}?v=4" defer></script>
    <script src="{{ asset('assets/js/tab_scroll.js') }}?v=2" defer></script>
    <script src="{{ asset('assets/js/app_reveal.js') }}?v=3" defer></script>
    <script src="{{ asset('assets/js/user_menu.js') }}?v=5" defer></script>
    <script src="{{ asset('assets/js/search_suggest.js') }}?v=3" defer></script>
    <script src="{{ asset('assets/js/password_toggle.js') }}?v=3" defer></script>
    <script src="{{ asset('assets/js/phone_input.js') }}?v=3" defer></script>
    <script src="{{ asset('assets/js/client_picker.js') }}?v=4" defer></script>
    <script src="{{ asset('assets/js/form_suggest.js') }}?v=7" defer></script>
    @stack('scripts')
    {{-- A client must save a delivery address (with a map pin): the popup shows on every page until they do. --}}
    @auth
        @php($me = auth()->user())
        @if ($me->role === 'client' && $me->client_id && $me->status === 'active'
            && ! \App\Models\ClientAddress::query()->where('client_id', $me->client_id)->exists())
            @include('client.profile._address_dialog', ['required' => true])
        @endif
    @endauth
</body>

</html>
