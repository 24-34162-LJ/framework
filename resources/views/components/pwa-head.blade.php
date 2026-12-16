{{-- Installable app (PWA): manifest, icons and service worker. Install needs HTTPS or localhost. --}}
<link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
<meta name="theme-color" content="#1f2f47">
<link rel="apple-touch-icon" href="{{ asset('assets/images/pwa/apple-touch-icon.png') }}">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="AstraTrack">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<script>
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () {
            navigator.serviceWorker.register('{{ asset('sw.js') }}').catch(function () {});
        });
    }
</script>
<script src="{{ asset('assets/js/pwa_install.js') }}?v=2" data-icon="{{ asset('assets/images/pwa/icon-192.png') }}" defer></script>
