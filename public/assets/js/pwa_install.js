// "Install AstraTrack" pop-up.
// Shows only when the app is NOT installed:
// - Chrome / Edge / Android: the browser fires `beforeinstallprompt` only while the app is not installed.
// - iPhone / iPad Safari: no such event, so it shows "Share > Add to Home Screen" steps unless already opened as the app.
// "Not now" hides it for 7 days.
(function () {
    var DISMISS_KEY = 'astratrack-install-dismissed';
    var DISMISS_DAYS = 7;

    var standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    if (standalone) return; // already running as the installed app

    function dismissedRecently() {
        try {
            var t = parseInt(localStorage.getItem(DISMISS_KEY) || '0', 10);
            return t && (Date.now() - t) < DISMISS_DAYS * 864e5;
        } catch (e) { return false; }
    }
    function rememberDismiss() {
        try { localStorage.setItem(DISMISS_KEY, String(Date.now())); } catch (e) {}
    }
    if (dismissedRecently()) return;

    var css = '' +
        '.pwa-pop{position:fixed;left:50%;bottom:20px;transform:translate(-50%,20px);opacity:0;z-index:9999;width:min(420px,calc(100% - 24px));' +
        'background:#fff;color:#1f2f47;border-radius:16px;box-shadow:0 12px 40px rgba(31,47,71,.25);padding:16px;display:flex;gap:14px;align-items:center;' +
        'font-family:inherit;transition:transform .25s ease,opacity .25s ease;box-sizing:border-box}' +
        '.pwa-pop.is-in{transform:translate(-50%,0);opacity:1}' +
        '.pwa-pop img{width:52px;height:52px;border-radius:12px;flex:none;border:1px solid #e3e8ef}' +
        '.pwa-pop__txt{flex:1;min-width:0;font-size:.9rem;line-height:1.4}' +
        '.pwa-pop__txt strong{display:block;font-size:1rem;margin-bottom:2px}' +
        '.pwa-pop__txt span{color:#5a6b82}' +
        '.pwa-pop__btns{display:flex;flex-direction:column;gap:6px;flex:none}' +
        '.pwa-pop button{font:inherit;font-size:.85rem;font-weight:600;border-radius:9px;padding:8px 14px;cursor:pointer;border:0}' +
        '.pwa-pop__yes{background:#1f2f47;color:#fff}' +
        '.pwa-pop__no{background:transparent;color:#5a6b82}' +
        '@media (max-width:640px){body:has(.tabbar) .pwa-pop{bottom:calc(76px + env(safe-area-inset-bottom))}}' +
        '@media (prefers-reduced-motion:reduce){.pwa-pop{transition:none}}';

    function show(opts) {
        if (document.querySelector('.pwa-pop')) return;
        var style = document.createElement('style');
        style.textContent = css;
        document.head.appendChild(style);

        var box = document.createElement('div');
        box.className = 'pwa-pop';
        box.setAttribute('role', 'dialog');
        box.setAttribute('aria-label', 'Install AstraTrack');
        box.innerHTML =
            '<img src="' + opts.icon + '" alt="">' +
            '<div class="pwa-pop__txt"><strong>Install AstraTrack</strong><span>' + opts.text + '</span></div>' +
            '<div class="pwa-pop__btns">' +
            (opts.onInstall ? '<button type="button" class="pwa-pop__yes">Install</button>' : '') +
            '<button type="button" class="pwa-pop__no">' + (opts.onInstall ? 'Not now' : 'Got it') + '</button>' +
            '</div>';
        document.body.appendChild(box);
        requestAnimationFrame(function () { box.classList.add('is-in'); });

        function close() {
            box.classList.remove('is-in');
            setTimeout(function () { box.remove(); }, 250);
        }
        box.querySelector('.pwa-pop__no').addEventListener('click', function () { rememberDismiss(); close(); });
        if (opts.onInstall) {
            box.querySelector('.pwa-pop__yes').addEventListener('click', function () { close(); opts.onInstall(); });
        }
        window.addEventListener('appinstalled', close);
    }

    var icon = (document.currentScript && document.currentScript.dataset.icon) || '';

    // Chrome, Edge, Android
    window.addEventListener('beforeinstallprompt', function (e) {
        e.preventDefault(); // use our pop-up instead of the browser's mini bar
        var deferred = e;
        setTimeout(function () {
            show({
                icon: icon,
                text: 'Open your shipments faster, right from your home screen.',
                onInstall: function () {
                    deferred.prompt();
                    deferred.userChoice.then(function (r) { if (r.outcome !== 'accepted') rememberDismiss(); });
                }
            });
        }, 1500);
    });

    // iPhone / iPad Safari (no install event there)
    var ua = navigator.userAgent;
    var isIOS = /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    var isSafari = /Safari/.test(ua) && !/CriOS|FxiOS|EdgiOS/.test(ua);
    if (isIOS && isSafari) {
        window.addEventListener('load', function () {
            setTimeout(function () {
                show({ icon: icon, text: 'Tap the Share button, then <b>Add to Home Screen</b>.' });
            }, 1500);
        });
    }
})();
