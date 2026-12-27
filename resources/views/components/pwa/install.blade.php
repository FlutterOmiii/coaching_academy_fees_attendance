{{--
    Registers the service worker and powers every install control on the page:
      - the slide-up "Install the app" banner (auto-shown once per 14 days)
      - any <x-pwa.install-button /> (login page, dashboard, user menu)
    Include once, before </body>.
--}}
<style>
    #pwa-install {
        position: fixed; z-index: 55; left: 12px; right: 12px;
        bottom: calc(env(safe-area-inset-bottom, 0px) + 76px);
        display: none; align-items: center; gap: 12px;
        max-width: 420px; margin: 0 auto; padding: 12px 14px;
        background: #fff; color: #0e1726; border: 1px solid #e0e6ed; border-radius: 12px;
        box-shadow: 0 8px 24px rgba(14, 23, 38, .18); font-size: 13px; line-height: 1.35;
    }
    #pwa-install.show { display: flex; }
    #pwa-install img { width: 40px; height: 40px; border-radius: 10px; flex: none; }
    #pwa-install .pwa-text { flex: 1; min-width: 0; }
    #pwa-install .pwa-text strong { display: block; font-size: 14px; }
    #pwa-install .pwa-text span { color: #506690; }
    #pwa-install .pwa-go {
        flex: none; border: 0; border-radius: 8px; padding: 8px 14px; cursor: pointer;
        font: inherit; font-weight: 700; color: #fff; background: #4361ee;
    }
    #pwa-install .pwa-x {
        flex: none; border: 0; background: transparent; cursor: pointer; padding: 4px 6px;
        font-size: 20px; line-height: 1; color: #888ea8;
    }
    @media (min-width: 1024px) {
        #pwa-install { left: 16px; right: auto; bottom: 16px; margin: 0; width: 380px; }
    }
    .dark #pwa-install { background: #0e1726; color: #e0e6ed; border-color: #1b2e4b; }
    .dark #pwa-install .pwa-text span { color: #888ea8; }

    /* <x-pwa.install-button /> — self-contained so it needs no Tailwind rebuild. */
    .pwa-btn {
        display: inline-flex; align-items: center; justify-content: center; gap: 8px;
        padding: 9px 16px; border-radius: 8px; cursor: pointer;
        font: inherit; font-weight: 700; font-size: 14px; line-height: 1.2;
        color: #4361ee; background: transparent; border: 1.5px solid #4361ee;
        transition: background .15s, color .15s;
    }
    .pwa-btn:hover, .pwa-btn:active { background: #4361ee; color: #fff; }
    .pwa-btn.block { display: flex; width: 100%; margin-top: 12px; padding: 12px 16px; }
    .pwa-btn.sm { padding: 6px 12px; font-size: 13px; }
</style>

<div id="pwa-install" role="dialog" aria-label="Install app">
    <img src="{{ \App\Support\PwaIcon::url('icon-192.png') }}" alt="" width="40" height="40">
    <div class="pwa-text">
        <strong>Install the app</strong>
        <span id="pwa-install-msg">Add it to your home screen for quick, full-screen access.</span>
    </div>
    <button type="button" class="pwa-go" id="pwa-install-go">Install</button>
    <button type="button" class="pwa-x" id="pwa-install-x" aria-label="Dismiss">&times;</button>
</div>

<script>
    (function () {
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function () {
                navigator.serviceWorker.register('/sw.js').catch(function () {});
            });
        }

        // Already running as the installed app: leave every install control hidden.
        var standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
        if (standalone) return;

        var KEY = 'pwa-install-dismissed';
        var SNOOZE_MS = 14 * 24 * 60 * 60 * 1000;
        var box = document.getElementById('pwa-install');
        var go = document.getElementById('pwa-install-go');
        var msg = document.getElementById('pwa-install-msg');
        var defaultMsg = msg.textContent;
        var deferred = null; // the browser's install prompt, once it offers one

        var ua = navigator.userAgent;
        var isIos = /iphone|ipad|ipod/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        var isIosSafari = isIos && /safari/i.test(ua) && !/crios|fxios|edgios|chrome|android/i.test(ua);

        var snoozed = false;
        try {
            var last = parseInt(localStorage.getItem(KEY) || '0', 10);
            snoozed = !!last && Date.now() - last < SNOOZE_MS;
        } catch (e) {}

        function setButtons(visible) {
            document.querySelectorAll('[data-pwa-install]').forEach(function (el) {
                el.style.display = visible ? '' : 'none';
            });
        }

        function hideBanner(remember) {
            box.classList.remove('show');
            if (remember) { try { localStorage.setItem(KEY, String(Date.now())); } catch (e) {} }
        }

        // manual = the browser gave us no one-tap prompt, so explain the steps instead.
        function showBanner(manual) {
            if (manual) {
                msg.textContent = isIos
                    ? 'Tap the Share button, then “Add to Home Screen”.'
                    : 'Open your browser menu (⋮) and choose “Install app” or “Add to Home screen”.';
                go.style.display = 'none';
            } else {
                msg.textContent = defaultMsg;
                go.style.display = '';
            }
            box.classList.add('show');
        }

        function promptInstall() {
            if (!deferred) { showBanner(true); return; }
            var evt = deferred;
            deferred = null; // a prompt can only be used once
            evt.prompt();
            evt.userChoice.then(function (choice) {
                hideBanner(false);
                if (choice && choice.outcome === 'accepted') setButtons(false);
            });
        }

        // The explicit "Install app" buttons are always available until installed.
        setButtons(true);
        document.addEventListener('click', function (e) {
            if (e.target.closest && e.target.closest('[data-pwa-install]')) promptInstall();
        });

        go.addEventListener('click', promptInstall);
        document.getElementById('pwa-install-x').addEventListener('click', function () { hideBanner(true); });

        // Chrome / Edge / Android hand us a real install prompt.
        window.addEventListener('beforeinstallprompt', function (e) {
            e.preventDefault();
            deferred = e;
            if (!snoozed) showBanner(false);
        });

        window.addEventListener('appinstalled', function () { hideBanner(false); setButtons(false); });

        // iPhone / iPad Safari has no install prompt at all — volunteer the steps.
        if (isIosSafari && !snoozed) showBanner(true);
    })();
</script>
