{{--
    FILE PURPOSE
    File   : resources/views/errors/layout.blade.php
    Feature: Error pages
    Purpose: Shared friendly error page (403, 404, 405, 419, 429, 500, 503). Uses no database or session, so it also
             works when those are the problem.
--}}
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title'): Astra Cargo</title>
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('assets/images/favicon-32.png') }}?v=2">
    <link rel="stylesheet" href="{{ asset('assets/css/theme.css') }}">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 16px; background: var(--color-bg); color: var(--color-ink); font: 16px/1.6 "Fira Sans", system-ui, sans-serif; }
        main { width: 100%; max-width: 480px; padding: 32px 24px; text-align: center; background: var(--color-surface); border: 1px solid var(--color-border); border-radius: 12px; }
        .code { margin: 12px 0 0; font-weight: 600; color: var(--color-muted); }
        h1 { margin: 4px 0 8px; font-size: 26px; line-height: 1.25; }
        p { margin: 0; }
        nav { display: flex; flex-wrap: wrap; gap: 12px; justify-content: center; margin-top: 24px; }
        a { display: inline-flex; align-items: center; min-height: 44px; padding: 0 20px; border: 1px solid var(--color-primary); border-radius: 8px; color: var(--color-primary); font-weight: 600; text-decoration: none; }
        a.primary { background: var(--color-primary); color: var(--color-on-primary); }
        a.primary:hover { background: var(--color-primary-hover); }
        a:focus-visible { outline: 3px solid var(--color-info); outline-offset: 2px; }
    </style>
</head>

<body>
    <main>
        <img src="{{ asset('assets/images/astra-logo-64.png') }}" alt="Astra Cargo" width="48" height="48">
        <p class="code">Error @yield('code')</p>
        <h1>@yield('title')</h1>
        <p>@yield('message')</p>
        <nav aria-label="Where to go next">
            @if (auth()->check())
                <a class="primary" href="/dashboard">Go to my dashboard</a>
            @else
                <a class="primary" href="{{ route('login') }}">Sign in</a>
            @endif
            <a href="/">Home page</a>
        </nav>
    </main>
</body>

</html>
