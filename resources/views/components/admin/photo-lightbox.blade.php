{{--
    Full-screen photo viewer, included once by layout/admin. Any element with
    data-photo-zoom="<image url>" (and optional data-caption) opens that image
    full screen on tap/click; tap anywhere, the ×, or Esc closes it.

    <button type="button" class="photo-zoom-btn" data-photo-zoom="{{ $url }}" data-caption="{{ $name }}">
        <img src="{{ $url }}" ...>
    </button>
--}}
<style>
    .photo-zoom-btn {
        display: block; padding: 0; border: 0; background: none; border-radius: 9999px;
        cursor: zoom-in; -webkit-tap-highlight-color: transparent; flex-shrink: 0;
    }
    .photo-zoom-btn:focus-visible { outline: 2px solid #4361ee; outline-offset: 3px; }

    /* Student avatar: photo or initials, sized without needing a Tailwind rebuild. */
    .sa {
        display: inline-grid; place-content: center; flex-shrink: 0; overflow: hidden; border-radius: 9999px;
        background: rgba(67, 97, 238, .1); color: #4361ee; font-weight: 700; line-height: 1;
        width: 36px; height: 36px; font-size: 12px;
    }
    .sa img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .sa-md { width: 44px; height: 44px; font-size: 14px; }
    .sa-lg { width: 64px; height: 64px; font-size: 20px; }
    button.sa { padding: 0; border: 0; }

    .photo-lightbox {
        position: fixed; inset: 0; z-index: 100; display: flex; flex-direction: column;
        align-items: center; justify-content: center;
        background: #000; cursor: zoom-out; touch-action: pinch-zoom;
        opacity: 0; transition: opacity .18s ease;
    }
    .photo-lightbox.open { opacity: 1; }
    /* Fill the screen (small camera photos scale up), never crop or stretch. */
    .photo-lightbox img {
        width: 100vw; height: 100vh; height: 100dvh;
        object-fit: contain; user-select: none; -webkit-user-drag: none;
    }
    .photo-lightbox .pl-caption {
        position: absolute; left: 0; right: 0; bottom: 0; padding: 28px 16px calc(env(safe-area-inset-bottom, 0px) + 16px);
        text-align: center; color: #fff; font-weight: 600; font-size: 15px;
        background: linear-gradient(transparent, rgba(0, 0, 0, .65)); pointer-events: none;
    }
    .photo-lightbox .pl-close {
        position: absolute; top: calc(env(safe-area-inset-top, 0px) + 12px); right: 12px;
        width: 44px; height: 44px; border: 0; border-radius: 9999px; cursor: pointer;
        font-size: 28px; line-height: 1; color: #fff; background: rgba(255, 255, 255, .16);
    }
</style>
<script>
    (function () {
        var box = null, lastFocus = null, prevOverflow = '';

        function close() {
            if (!box) return;
            var el = box;
            box = null;
            el.classList.remove('open');
            document.body.style.overflow = prevOverflow;
            document.removeEventListener('keydown', onKey);
            setTimeout(function () { el.remove(); }, 180);
            if (lastFocus && lastFocus.focus) lastFocus.focus();
        }

        function onKey(e) { if (e.key === 'Escape') close(); }

        function open(src, caption) {
            if (box) return;
            lastFocus = document.activeElement;

            box = document.createElement('div');
            box.className = 'photo-lightbox';
            box.setAttribute('role', 'dialog');
            box.setAttribute('aria-modal', 'true');
            box.setAttribute('aria-label', caption || 'Photo');

            var img = document.createElement('img');
            img.src = src;
            img.alt = caption || '';

            var x = document.createElement('button');
            x.type = 'button';
            x.className = 'pl-close';
            x.setAttribute('aria-label', 'Close');
            x.innerHTML = '&times;';

            box.appendChild(img);
            if (caption) {
                var cap = document.createElement('div');
                cap.className = 'pl-caption';
                cap.textContent = caption;
                box.appendChild(cap);
            }
            box.appendChild(x);

            box.addEventListener('click', close); // tap anywhere to close
            document.addEventListener('keydown', onKey);
            prevOverflow = document.body.style.overflow;
            document.body.style.overflow = 'hidden';
            document.body.appendChild(box);
            requestAnimationFrame(function () { box.classList.add('open'); });
            x.focus();
        }

        document.addEventListener('click', function (e) {
            var t = e.target.closest && e.target.closest('[data-photo-zoom]');
            if (!t) return;
            e.preventDefault();
            open(t.getAttribute('data-photo-zoom'), t.getAttribute('data-caption'));
        });
    })();
</script>
