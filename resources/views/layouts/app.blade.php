@php
    $isDark = ($settings->theme ?? 'light_blue') === 'dark';
    $lang = $settings->language ?? app()->getLocale();
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}" class="{{ $isDark ? 'dark' : '' }}">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="theme-color" content="#004CB1">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="default">
  <meta name="apple-mobile-web-app-title" content="FlowEra">
  <link rel="manifest" href="/manifest.json">
  <link rel="icon" type="image/png" sizes="192x192" href="/pwa/icon-192.png">
  <link rel="apple-touch-icon" sizes="180x180" href="/pwa/icon-180.png">
  <script>
    // Capture the install prompt as early as possible: Chrome fires
    // beforeinstallprompt once, and a listener registered late (after
    // the chat scripts) can miss it, leaving the Install button dead.
    window.deferredPwaPrompt = null;
    window.addEventListener('beforeinstallprompt', (e) => {
      e.preventDefault();
      window.deferredPwaPrompt = e;
      window.dispatchEvent(new CustomEvent('flowera:pwa-installable'));
    });
    window.addEventListener('appinstalled', () => {
      window.deferredPwaPrompt = null;
      window.dispatchEvent(new CustomEvent('flowera:pwa-installed'));
    });
  </script>
  <title>@yield('title', 'FlowEra — Komunikasi Tim Real-Time')</title>
  <link rel="preconnect" href="https://cdn.tailwindcss.com">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
  <script id="tailwind-config">
    globalThis.tailwind = globalThis.tailwind || {};
    globalThis.tailwind.config = {
      darkMode: 'class',
      theme: {
        extend: {
          colors: {
            'success': '#15803D',
            'on-success': '#FFFFFF',
            'success-container': '#DCFCE7',
            'on-success-container': '#14532D',
            'warning': '#B45309',
            'on-warning': '#FFFFFF',
            'warning-container': '#FEF3C7',
            'on-warning-container': '#78350F',
            'info': '#0369A1',
            'on-info': '#FFFFFF',
            'info-container': '#E0F2FE',
            'on-info-container': '#0C4A6E',
            'light-primary': '#004CB1',
            'light-on-primary': '#FFFFFF',
            'light-primary-container': '#1A64D9',
            'light-on-primary-container': '#E5EAFF',
            'light-secondary': '#4A5E8B',
            'light-on-secondary': '#FFFFFF',
            'light-secondary-container': '#D9E2FF',
            'light-on-secondary-container': '#1A2F59',
            'light-tertiary': '#8C3800',
            'light-on-tertiary': '#FFFFFF',
            'light-tertiary-container': '#FFDBCC',
            'light-on-tertiary-container': '#561F00',
            'light-error': '#BA1A1A',
            'light-on-error': '#FFFFFF',
            'light-error-container': '#FFDAD6',
            'light-on-error-container': '#93000A',
            'light-background': '#FAF8FF',
            'light-on-background': '#191B23',
            'light-surface': '#FAF8FF',
            'light-surface-dim': '#D8D9E3',
            'light-surface-bright': '#FAF8FF',
            'light-surface-container-lowest': '#FFFFFF',
            'light-surface-container-low': '#F2F3FD',
            'light-surface-container': '#EDEDF7',
            'light-surface-container-high': '#E7E7F2',
            'light-surface-container-highest': '#E1E2EC',
            'light-on-surface': '#191B23',
            'light-surface-variant': '#DEE2F2',
            'light-on-surface-variant': '#424654',
            'light-outline': '#737785',
            'light-outline-variant': '#C2C6D6',
            'light-inverse-surface': '#2E3038',
            'light-inverse-on-surface': '#EFF0FA',
            'light-inverse-primary': '#B0C6FF',
            'dark-primary': '#B0C6FF',
            'dark-on-primary': '#002D6E',
            'dark-primary-container': '#1A64D9',
            'dark-on-primary-container': '#E5EAFF',
            'dark-secondary': '#B2C6F9',
            'dark-on-secondary': '#1A2F59',
            'dark-secondary-container': '#354874',
            'dark-on-secondary-container': '#D9E2FF',
            'dark-error': '#FFB4AB',
            'dark-error-container': '#93000A',
            'dark-on-error-container': '#FFDAD6',
            'dark-background': '#11131A',
            'dark-surface': '#11131A',
            'dark-surface-container-lowest': '#0C0E15',
            'dark-surface-container-low': '#191B23',
            'dark-surface-container': '#1D1F27',
            'dark-surface-container-high': '#272A31',
            'dark-on-surface': '#E1E2EC',
            'dark-on-surface-variant': '#C2C6D6',
            'dark-outline-variant': '#424654',
          },
          borderRadius: {
            'sm': '4px',
            'DEFAULT': '8px',
            'md': '12px',
            'lg': '16px',
            'xl': '24px',
            'full': '9999px',
          },
          spacing: {
            'gutter-xs': '4px',
            'gutter-sm': '8px',
            'gutter-md': '12px',
            'gutter-lg': '16px',
            'gutter-xl': '24px',
            'section': '32px',
            'page-margin': '20px',
          },
          fontFamily: {
            'display': ['"Afacad Flux"', 'sans-serif'],
            'headline': ['"Afacad Flux"', 'sans-serif'],
            'title': ['"Instrument Sans"', 'sans-serif'],
            'body': ['"Instrument Sans"', 'sans-serif'],
            'label': ['"Instrument Sans"', 'sans-serif'],
            'mono': ['"Source Code Pro"', 'monospace'],
          },
          fontSize: {
            'display-lg': ['36px', { lineHeight: '42px', letterSpacing: '-0.5px', fontWeight: '700' }],
            'headline-lg': ['28px', { lineHeight: '34px', letterSpacing: '-0.25px', fontWeight: '700' }],
            'headline-md': ['22px', { lineHeight: '28px', letterSpacing: '-0.15px', fontWeight: '600' }],
            'headline-sm': ['18px', { lineHeight: '24px', letterSpacing: '0px', fontWeight: '600' }],
            'title-md': ['16px', { lineHeight: '22px', letterSpacing: '0px', fontWeight: '600' }],
            'body-lg': ['15px', { lineHeight: '22px', letterSpacing: '0px', fontWeight: '400' }],
            'body-md': ['14px', { lineHeight: '20px', letterSpacing: '0px', fontWeight: '400' }],
            'body-sm': ['12px', { lineHeight: '16px', letterSpacing: '0.1px', fontWeight: '400' }],
            'label-lg': ['14px', { lineHeight: '20px', letterSpacing: '0.1px', fontWeight: '600' }],
            'label-md': ['12px', { lineHeight: '16px', letterSpacing: '0.2px', fontWeight: '600' }],
            'label-sm': ['11px', { lineHeight: '14px', letterSpacing: '0.3px', fontWeight: '600' }],
            'mono-sm': ['12px', { lineHeight: '16px', letterSpacing: '0px', fontWeight: '500' }],
          },
        },
      },
    };
  </script>
  <link href="https://fonts.googleapis.com/css2?family=Afacad+Flux:wght@400..700&family=Instrument+Sans:wght@400;500;600;700&family=Source+Code+Pro:wght@400;500&display=swap" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet">
  <style>
    .material-symbols-outlined { display: inline-block; width: 1em; height: 1em; line-height: 1 !important; box-sizing: content-box; overflow: hidden; white-space: nowrap; direction: ltr; vertical-align: middle; }
    [hidden] { display: none !important; }
    /* Hidden composer popovers/preview/modals must never cover or
       intercept taps meant for the composer underneath them. */
    #mention-popover[hidden], #emoji-popover[hidden],
    #attachment-preview[hidden], #reply-preview[hidden],
    #new-chat-modal[hidden], #starred-modal[hidden],
    #user-info-modal[hidden], #media-viewer-modal[hidden],
    #call-modal[hidden] { display: none !important; pointer-events: none !important; }
    #message-form { pointer-events: auto; }
    #flash-status, #flash-error { pointer-events: none; }
    #flash-status button, #flash-error button { pointer-events: auto; }
    html, body { overflow-x: hidden; }
    [data-avatar] { border-radius: 9999px; overflow: hidden; aspect-ratio: 1 / 1; flex: none; }
    [data-avatar] > img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; border-radius: 9999px; }
    #messages-feed { overflow-x: hidden; }
    #messages-feed [data-message-id] { max-width: min(85%, 32rem); overflow-wrap: anywhere; word-break: break-word; }
    #messages-feed [data-message-id] img, #messages-feed [data-message-id] video { max-width: 100%; }
    /* Swipe-right-to-reply (WhatsApp-style): vertical scrolling stays
       native (pan-y), horizontal drag is handled by pointer events. */
    #messages-feed [data-message-id] { touch-action: pan-y; }
    #messages-feed [data-message-id] img { -webkit-user-drag: none; user-select: none; }
    #messages-feed [data-message-id].flowera-swipe-replying { will-change: transform; }
    .flowera-reply-arrow { position: absolute; top: 50%; left: -2.1rem; transform: translateY(-50%) scale(.7); width: 1.7rem; height: 1.7rem; border-radius: 9999px; display: flex; align-items: center; justify-content: center; background: #004CB1; color: #fff; opacity: 0; pointer-events: none; box-shadow: 0 2px 8px rgba(0,0,0,.25); z-index: 5; }
    .flowera-reply-arrow .material-symbols-outlined { font-size: 17px; }
    #messages-feed [data-message-id].self-start .flowera-reply-arrow { left: .35rem; }
    #messages-feed [data-message-id].flowera-jump-highlight { outline: 3px solid rgba(0,76,177,.55); outline-offset: 2px; transition: outline-color .3s ease; }
    [data-reply-quote] { cursor: pointer; text-align: left; width: 100%; }
    /* Clickable URLs in message bubbles. Own bubbles keep a light
       background in both themes, so the dark variant only applies
       to other people's bubbles. Long URLs wrap inside the bubble. */
    #messages-feed a.flowera-message-link { color: #004CB1; text-decoration: underline; text-underline-offset: 2px; overflow-wrap: anywhere; word-break: break-word; cursor: pointer; }
    #messages-feed a.flowera-message-link:hover { text-decoration-thickness: 2px; }
    .dark #messages-feed [data-message-id].self-start a.flowera-message-link { color: #B0C6FF; }
    /* Unread chat list styling is driven by data-unread-count itself,
       not only by utility classes, so snapshot/poll/presence updates
       that rewrite classes can never silently un-bold an unread chat. */
    .chat-list-item[data-unread-count]:not([data-unread-count="0"]) [data-chat-name] { font-weight: 800; }
    .chat-list-item[data-unread-count]:not([data-unread-count="0"]) [data-last-preview-wrap] { font-weight: 700; color: #191B23; }
    .dark .chat-list-item[data-unread-count]:not([data-unread-count="0"]) [data-last-preview-wrap] { color: #E1E2EC; }
    .chat-list-item[data-unread-count]:not([data-unread-count="0"]) [data-last-time] { font-weight: 700; color: #004CB1; }
    .dark .chat-list-item[data-unread-count]:not([data-unread-count="0"]) [data-last-time] { color: #B0C6FF; }
  </style>
  @stack('head')
</head>
<body class="@yield('body-class', 'bg-light-surface text-light-on-surface dark:bg-dark-surface dark:text-dark-on-surface font-body antialiased')">
  @if(session('status'))
    <div id="flash-status" class="fixed bottom-4 right-4 z-50 max-w-sm px-gutter-lg py-gutter-md rounded-lg bg-light-inverse-surface text-light-inverse-on-surface shadow-lg flex items-center justify-between gap-gutter-md text-body-md">
      <span>{{ session('status') }}</span>
      <button type="button" onclick="this.parentElement.remove()" class="text-light-inverse-primary hover:underline text-label-md cursor-pointer">Tutup</button>
    </div>
    <script>setTimeout(() => document.getElementById('flash-status')?.remove(), 5000);</script>
  @endif

  @if($errors->any() && !View::hasSection('inline-errors'))
    <div id="flash-error" class="fixed bottom-4 right-4 z-50 max-w-sm px-gutter-lg py-gutter-md rounded-lg bg-light-error-container text-light-on-error-container border border-light-error/30 shadow-lg flex items-center justify-between gap-gutter-md text-body-md">
      <span>{{ $errors->first() }}</span>
      <button type="button" onclick="this.parentElement.remove()" class="font-semibold hover:underline text-label-md cursor-pointer">Tutup</button>
    </div>
  @endif

  <div id="spa-root">
    @yield('content')
  </div>

  <script>
    window.previewFloweraSound = function (type = 'chime') {
      try {
        const AudioCtx = window.AudioContext || window.webkitAudioContext;
        if (!AudioCtx) return;
        const ctx = new AudioCtx();
        const now = ctx.currentTime;
        const patterns = {
          chime: [[587.33, 0, 0.25], [880, 0.11, 0.25]],
          pop: [[420, 0, 0.12], [760, 0.05, 0.14]],
          bell: [[1046.5, 0, 0.35]],
          droplet: [[620, 0, 0.1], [1120, 0.07, 0.18]],
          marimba: [[523.25, 0, 0.16], [659.25, 0.09, 0.16], [783.99, 0.18, 0.22]],
          ding: [[880, 0, 0.2]],
        };
        const notes = patterns[type] || patterns.chime;
        notes.forEach(([freq, delay, dur]) => {
          const osc = ctx.createOscillator();
          const gain = ctx.createGain();
          osc.type = 'sine';
          osc.frequency.setValueAtTime(freq, now + delay);
          gain.gain.setValueAtTime(0.001, now + delay);
          gain.gain.exponentialRampToValueAtTime(0.14, now + delay + 0.02);
          gain.gain.exponentialRampToValueAtTime(0.001, now + delay + dur);
          osc.connect(gain);
          gain.connect(ctx.destination);
          osc.start(now + delay);
          osc.stop(now + delay + dur + 0.02);
        });
      } catch (e) {}
    };

    window.isFloweraPwaInstalled = function () {
      return window.matchMedia('(display-mode: standalone)').matches
        || window.navigator.standalone === true;
    };

    // Returns 'accepted', 'dismissed', 'installed', or 'unavailable'
    // (browser has not offered an install prompt: iOS Safari, already
    // installed, or install criteria not met yet).
    window.installFloweraPwa = async function () {
      if (window.isFloweraPwaInstalled()) return 'installed';
      const isMobile = /Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent);
      if (window.deferredPwaPrompt) {
        const promptEvent = window.deferredPwaPrompt;
        window.deferredPwaPrompt = null;
        await promptEvent.prompt();
        const choice = await promptEvent.userChoice;
        if (choice?.outcome === 'accepted') {
          await window.subscribeFloweraPush?.(false);
          return 'accepted';
        }
        return 'dismissed';
      }
      if (isMobile) {
        alert('Untuk memasang FlowEra: ketuk menu browser (ikon titik tiga / Share) lalu pilih "Install App" / "Add to Home Screen".');
      } else {
        alert('Untuk memasang FlowEra di PC: klik ikon Install di ujung kanan address bar browser Anda.');
      }
      return 'unavailable';
    };

    const FLOWERA_VAPID_PUBLIC_KEY = @json(config('webpush.vapid.public_key'));

    function urlBase64ToUint8Array(base64String) {
      const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
      const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
      const rawData = atob(base64);
      return Uint8Array.from([...rawData].map((char) => char.charCodeAt(0)));
    }

    window.subscribeFloweraPush = async function (interactive = true) {
      if (!('serviceWorker' in navigator) || !('PushManager' in window) || !FLOWERA_VAPID_PUBLIC_KEY) {
        if (interactive) alert('Browser ini belum mendukung Web Push Notification.');
        return false;
      }

      if (Notification.permission === 'denied') {
        if (interactive) alert('Izin notifikasi diblokir di browser. Aktifkan melalui pengaturan situs browser.');
        return false;
      }

      const permission = Notification.permission === 'granted'
        ? 'granted'
        : (interactive ? await Notification.requestPermission() : 'default');

      if (permission !== 'granted') return false;

      const reg = await navigator.serviceWorker.ready;
      let subscription = await reg.pushManager.getSubscription();
      if (!subscription) {
        subscription = await reg.pushManager.subscribe({
          userVisibleOnly: true,
          applicationServerKey: urlBase64ToUint8Array(FLOWERA_VAPID_PUBLIC_KEY),
        });
      }

      const json = subscription.toJSON();
      const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
      await fetch('/push/subscribe', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': csrf,
          'Accept': 'application/json',
        },
        body: JSON.stringify({
          endpoint: json.endpoint,
          keys: json.keys,
          contentEncoding: (PushManager.supportedContentEncodings || ['aesgcm'])[0],
        }),
      });

      if (interactive) alert('Notifikasi Push PWA aktif! Pesan baru akan tetap muncul meskipun aplikasi ditutup.');
      return true;
    };

    if ('serviceWorker' in navigator) {
      navigator.serviceWorker.register('/sw.js', { scope: '/' }).then(() => {
        @auth
        if ('Notification' in window && Notification.permission === 'granted') {
          window.subscribeFloweraPush(false).catch(() => {});
        }
        @endauth
      }).catch(() => {});
    }
  </script>
  @stack('scripts')
  <script>
    // Seamless SPA Navigation (no full page reload across all menus)
    (function () {
      if (window.__floweraSpaInit) return;
      window.__floweraSpaInit = true;

      const spaCache = new Map();
      let navSeq = 0;
      // Track page intervals; cleared on every clean render so old
      // pages never keep polling/rendering over the new page.
      if (!window.__floweraIntervalTracking) {
        window.__floweraIntervalTracking = true;
        window.__floweraIntervals = window.__floweraIntervals || [];
        const origSetInterval = window.setInterval.bind(window);
        window.setInterval = function (...args) {
          const id = origSetInterval(...args);
          window.__floweraIntervals.push(id);
          return id;
        };
      }
      const CACHE_TTL_MS = 60000;
      // Token/settings change often: never serve them stale beyond a
      // render-then-revalidate pass, and mutations invalidate them.
      const FRESH_PATHS = ['/token-tracker', '/settings'];
      const ttlFor = (url) => {
        const path = new URL(url, window.location.origin).pathname;
        // Chat list unread badges/bold must never be served stale:
        // always revalidate /chat in the background after render.
        if (path === '/chat' || path.startsWith('/chat/')) return 0;
        return FRESH_PATHS.some((p) => path === p || path.startsWith(p + '/')) ? 0 : CACHE_TTL_MS;
      };
      const escHtml = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

      // Swap every avatar image of one user when their animated-avatar
      // state changes (idle/working/building/waking/milestone). The
      // chat page extends this with group-member/cache updates.
      window.floweraApplyAvatarState = function (data) {
        if (!data || !data.user_id || !data.avatar_url) return;
        document.querySelectorAll(`[data-user-avatar-id="${data.user_id}"]`).forEach((el) => {
          el.dataset.avatarState = data.avatar_state || 'idle';
          const img = el.tagName === 'IMG' ? el : el.querySelector('img');
          if (img) {
            if (img.getAttribute('src') !== data.avatar_url) img.src = data.avatar_url;
          } else {
            const created = document.createElement('img');
            created.src = data.avatar_url;
            created.alt = '';
            created.loading = 'lazy';
            created.decoding = 'async';
            created.className = 'absolute inset-0 w-full h-full object-cover';
            created.onerror = () => created.remove();
            el.appendChild(created);
          }
        });
        if (data.avatar_state_label) {
          document.querySelectorAll('[data-avatar-state-label]').forEach((el) => {
            el.textContent = data.avatar_state_label;
          });
        }
        const b = window.__floweraBootstrap;
        if (b) {
          (b.conversations || []).forEach((c) => {
            if (c.avatar_user_id === data.user_id) {
              c.avatar_url = data.avatar_url;
              c.avatar_state = data.avatar_state;
              c.avatar_animations = data.avatar_animations;
            }
          });
          (b.contacts || []).forEach((c) => {
            if (c.id === data.user_id) {
              c.avatar_url = data.avatar_url;
              c.avatar_state = data.avatar_state;
              c.avatar_animations = data.avatar_animations;
            }
          });
          if (b.user && b.user.id === data.user_id) {
            b.user.avatar_url = data.avatar_url;
            b.user.avatar_state = data.avatar_state;
            b.user.avatar_animations = data.avatar_animations;
          }
        }
      };

      // Public invalidation hook: drop cached pages (optionally only
      // matching paths) and refresh the bootstrap snapshot.
      window.floweraInvalidateCache = function (paths) {
        [...spaCache.keys()].forEach((key) => {
          const path = new URL(key).pathname;
          if (!paths || paths.some((p) => path === p || path.startsWith(p + '/') || path.startsWith(p + '?'))) {
            spaCache.delete(key);
          }
        });
        if (typeof window.floweraRefreshBootstrap === 'function') window.floweraRefreshBootstrap();
      };

      // Any same-origin mutation invalidates the affected menus, so a
      // sent message / changed setting / token report is never followed
      // by a 60-second-stale page.
      if (!window.__floweraFetchWrapped) {
        window.__floweraFetchWrapped = true;
        const origFetch = window.fetch.bind(window);
        window.fetch = async function (input, init) {
          const res = await origFetch(input, init);
          try {
            const method = (init?.method || (input instanceof Request ? input.method : 'GET')).toUpperCase();
            const rawUrl = typeof input === 'string' ? input : input.url;
            const path = new URL(rawUrl, window.location.origin).pathname;
            if (method !== 'GET' && res.ok) {
              if (path.startsWith('/settings') || path.startsWith('/profile')) window.floweraInvalidateCache(['/settings', '/chat', '/groups', '/contacts', '/token-tracker']);
              else if (path.startsWith('/token-tracker')) window.floweraInvalidateCache(['/token-tracker']);
              else if (path.startsWith('/chat') || path.startsWith('/uploads') || path.startsWith('/groups') || path.startsWith('/messages')) {
                window.floweraInvalidateCache(['/chat', '/groups']);
              }
            }
          } catch (e) {}
          return res;
        };
      }

      // Instant summary rendered from the bootstrap snapshot (phone
      // cache) while the full menu HTML is still loading. Replaced by
      // the real page as soon as it arrives; never blocks on network.
      function bootstrapSummaryHtml(path) {
        const data = window.__floweraBootstrap;
        if (!data) return null;
        const avatar = (url, initials, name, userId, state) => `<span data-avatar${userId ? ` data-user-avatar-id="${userId}" data-avatar-state="${escHtml(state || 'idle')}"` : ''} class="w-11 h-11 rounded-full bg-light-secondary-container text-light-on-secondary-container flex items-center justify-center font-headline text-label-lg shrink-0 overflow-hidden relative"><span aria-hidden="true">${escHtml(initials || 'FL')}</span>${url ? `<img src="${escHtml(url)}" alt="${escHtml(name || '')}" loading="lazy" decoding="async" class="absolute inset-0 w-full h-full object-cover" onerror="this.remove()">` : ''}</span>`;
        const row = (title, sub, url, initials, userId, state, unread) => `<div class="px-gutter-lg py-gutter-md border-b border-light-outline-variant/40 flex items-center gap-gutter-md">${avatar(url, initials, title, userId, state)}<div class="min-w-0"><p class="text-title-md truncate ${unread ? 'font-extrabold' : ''}">${escHtml(title)}</p><p class="text-body-md truncate ${unread ? 'font-bold text-light-on-surface dark:text-dark-on-surface' : 'text-light-on-surface-variant'}">${escHtml(sub || '')}</p></div>${unread ? `<span class="ml-auto min-w-[20px] h-5 px-1.5 rounded-full bg-light-primary-container text-light-on-primary text-label-md flex items-center justify-center tabular-nums shrink-0">${unread > 99 ? '99+' : unread}</span>` : ''}</div>`;
        let title = null; let rows = '';
        if (path === '/chat' || path.startsWith('/chat?')) {
          title = 'Chat';
          rows = (data.conversations || []).filter((c) => !c.is_archived).slice(0, 30)
            .map((c) => row(c.name, c.preview || '', c.avatar_url, c.initials, c.avatar_user_id, c.avatar_state, c.unread_count || 0)).join('');
        } else if (path.startsWith('/groups')) {
          title = 'Grup & Komunitas';
          rows = (data.groups || []).slice(0, 30).map((c) => row(c.name, c.preview, c.avatar_url, c.initials, c.avatar_user_id, c.avatar_state)).join('')
            || row('Belum ada grup', '');
        } else if (path.startsWith('/token-tracker')) {
          title = 'Token Tracker';
          rows = (data.token_tracker || []).map((u) => row(u.worker_name,
            `Mingguan ${u.weekly_used_percent}% • Extra ${u.extra_tokens_used_percent ?? '-'}% • Sisa ${u.extra_tokens_left ?? '-'}`)).join('')
            || row('Belum ada laporan token', '');
        } else if (path.startsWith('/settings')) {
          title = 'Pengaturan & Profil';
          rows = row(data.user?.name, data.user?.email, data.user?.avatar_url, data.user?.initials, data.user?.id, data.user?.avatar_state)
            + row('Tema', data.settings?.theme || '-')
            + row('Bahasa', data.settings?.language || '-')
            + (data.contacts || []).slice(0, 20).map((c) => row(c.name, c.division || c.job_title || '', c.avatar_url, c.initials, c.id, c.avatar_state)).join('');
        }
        if (!title) return null;
        return `<div class="min-h-screen bg-light-surface dark:bg-dark-surface"><header class="px-gutter-lg py-gutter-xl"><h1 class="font-headline text-headline-lg">${escHtml(title)}</h1><p class="text-body-sm text-light-on-surface-variant">Memuat versi terbaru…</p></header><div>${rows}</div></div>`;
      }

      // A page swap must never eat a half-typed message: capture the
      // composer (value, cursor, focus, conversation) before the
      // root is replaced and restore it into the new page. This was
      // the "keyboard suddenly closes, text gone" bug: the SPA
      // stale-while-revalidate re-render replaced #spa-root,
      // destroying the focused textarea mid-typing.
      function captureComposerState() {
        const input = document.getElementById('message-input');
        if (!input) return null;
        const state = {
          value: input.value,
          selectionStart: input.selectionStart,
          selectionEnd: input.selectionEnd,
          focused: document.activeElement === input,
          convId: Number(window.__floweraCurrentConvId || 0),
        };
        // Persist as the per-conversation draft too, so even a full
        // reload right after the swap keeps the text.
        if (state.convId && window.__floweraDraftKeyPrefix) {
          try {
            const key = window.__floweraDraftKeyPrefix + state.convId;
            if (state.value) localStorage.setItem(key, state.value);
            else localStorage.removeItem(key);
          } catch (e) {}
        }
        return state;
      }
      function restoreComposerState(state) {
        if (!state) return;
        const input = document.getElementById('message-input');
        if (!input) return;
        const convId = Number(window.__floweraCurrentConvId || 0);
        if (state.convId && convId && state.convId !== convId) return;
        if (state.value && input.value !== state.value) {
          input.value = state.value;
          input.dispatchEvent(new Event('input', { bubbles: true }));
        }
        if (state.focused) {
          input.focus({ preventScroll: true });
          try {
            input.setSelectionRange(
              state.selectionStart ?? input.value.length,
              state.selectionEnd ?? input.value.length);
          } catch (e) {}
        }
      }
      const composerIsTyping = () => {
        const input = document.getElementById('message-input');
        // A picked-but-unsent attachment preview also blocks the
        // background re-render, so the media preview cannot vanish
        // before sending (explicit navigation restores it instead).
        return (!!input && document.activeElement === input)
          || !!window.__floweraAttachmentPreview?.file;
      };

      function showBootstrapSummary(url) {
        const parsed = new URL(url, window.location.origin);
        const html = bootstrapSummaryHtml(parsed.pathname + (parsed.search || ''));
        if (!html) return false;
        const curRoot = document.getElementById('spa-root');
        if (!curRoot) return false;
        captureComposerState();
        curRoot.innerHTML = html;
        window.scrollTo(0, 0);
        return true;
      }

      // Apply the cached bootstrap snapshot to the server-rendered chat
      // list immediately (preview/time/unread), then revalidate.
      window.floweraApplyBootstrapToChatList = function () {
        const data = window.__floweraBootstrap;
        if (!data?.conversations) return;
        let missingUnreadItem = false;
        data.conversations.forEach((c) => {
          const item = document.querySelector(`.chat-list-item[data-conv-id="${c.id}"]`);
          if (!item) {
            if ((c.unread_count || 0) > 0 && !c.is_archived) missingUnreadItem = true;
            return;
          }
          const preview = item.querySelector('[data-last-preview]');
          if (preview && c.preview && !preview.classList.contains('italic')) preview.textContent = c.preview;
          if (c.last_message_id) item.dataset.lastMessageId = c.last_message_id;
          if (c.last_sender_id) item.dataset.lastSenderId = c.last_sender_id;
          window.floweraSetListTick?.(item, c.last_receipt_state || 'sent',
            Number(c.last_sender_id) === Number(data.user?.id));
          const time = item.querySelector('[data-last-time]');
          if (time && c.last_time) time.textContent = c.last_time;
          // Apply unread badge/bold from the snapshot, but never let a
          // stale cached snapshot undo a newer realtime badge.
          const snapshotAt = data.generated_at ? Date.parse(data.generated_at) : 0;
          const itemAt = Number(item.dataset.unreadUpdatedAt || 0);
          if (window.floweraSetChatItemUnread && (!snapshotAt || snapshotAt >= itemAt)) {
            const isOpenRoom = Number(c.id) === Number(window.__floweraCurrentConvId)
              && window.floweraRoomVisible?.();
            // A cached snapshot from before this page rendered must
            // never downgrade the server-rendered unread count: that
            // silently removed the badge and bold text from chats
            // Pak Riza had not opened yet. A fresh snapshot fetched
            // after page load may still clear it normally.
            const renderedAt = Number(window.__floweraPageRenderedAt || 0);
            const staleSnapshot = snapshotAt && renderedAt && snapshotAt < renderedAt;
            const currentUnread = Number(item.dataset.unreadCount || 0);
            const currentMention = Number(item.dataset.mentionUnreadCount || 0);
            const nextUnread = staleSnapshot ? Math.max(currentUnread, c.unread_count || 0) : (c.unread_count || 0);
            const nextMention = staleSnapshot ? Math.max(currentMention, c.mention_unread_count || 0) : (c.mention_unread_count || 0);
            window.floweraSetChatItemUnread(item, isOpenRoom ? 0 : nextUnread);
            window.floweraSetChatItemMention?.(item, isOpenRoom ? 0 : nextMention);
          }
          const av = item.querySelector('[data-avatar]');
          if (av && c.avatar_url) {
            if (c.avatar_user_id) {
              av.dataset.userAvatarId = c.avatar_user_id;
              av.dataset.avatarState = c.avatar_state || 'idle';
            }
            const existing = av.querySelector('img');
            if (existing) {
              if (existing.getAttribute('src') !== c.avatar_url) existing.src = c.avatar_url;
            } else {
              const img = document.createElement('img');
              img.src = c.avatar_url; img.alt = c.name || '';
              img.loading = 'lazy'; img.decoding = 'async';
              img.className = 'absolute inset-0 w-full h-full object-cover';
              img.onerror = () => img.remove();
              av.appendChild(img);
            }
          }
        });
        // A brand-new private chat is not in the DOM yet: poll-list
        // creates its item with bold + badge instead of dropping it.
        if (missingUnreadItem) window.floweraRefreshChatList?.();
      };
      const isChatPage = () => window.location.pathname.startsWith('/chat');

      function isSpaLink(link) {
        if (!link) return false;
        if (link.hasAttribute('download') || link.target === '_blank' || link.hasAttribute('data-no-spa')) return false;
        // Chat list items are handled by openConversation (room sync +
        // mark-read only on real open); SPA/prefetch must never fetch
        // the room page in the background or unread disappears.
        if (link.classList.contains('chat-list-item')) return false;
        const href = link.getAttribute('href');
        if (!href || href.startsWith('#') || href.startsWith('mailto:') || href.startsWith('tel:')) return false;
        const url = new URL(href, window.location.origin);
        if (/^\/chat\/\d+/.test(url.pathname)) return false;
        // Admin pages may show a one-time API key: never SPA-cache them.
        if (url.pathname.startsWith('/admin')) return false;
        return url.origin === window.location.origin ? url.href : false;
      }

      async function fetchHtml(url, prefetch = false) {
        const res = await fetch(url, {
          headers: { 'X-Flowera-SPA': '1', 'Accept': 'text/html',
            ...(prefetch ? { 'X-Flowera-Prefetch': '1' } : {}) },
        });
        if (!res.ok || (res.redirected && res.url.includes('/login'))) {
          return null;
        }
        const html = await res.text();
        if (!new URL(url).pathname.startsWith('/admin')) {
          spaCache.set(url, { html, finalUrl: res.url || url, ts: Date.now() });
        }
        return { html, finalUrl: res.url || url };
      }

      function renderHtml(html, finalUrl, pushState) {
        const doc = new DOMParser().parseFromString(html, 'text/html');
        const nextRoot = doc.getElementById('spa-root');
        const curRoot = document.getElementById('spa-root');
        if (!nextRoot || !curRoot) return false;

        // Clean replace only: the fetched page already contains its own
        // nav/header, so stacking it over the old page (overlay) left
        // the old chat header and a duplicate nav in the DOM.
        nextRoot.querySelectorAll('#spa-root, #spa-page-overlay').forEach((el) => el.remove());
        document.querySelectorAll('#spa-page-overlay').forEach((el) => el.remove());
        if (window.__floweraIntervals) {
          window.__floweraIntervals.forEach((id) => clearInterval(id));
          window.__floweraIntervals = [];
        }
        try { window.__floweraPusher?.disconnect?.(); } catch (e) {}
        window.__floweraPusher = null;
        window.floweraPusherConnected = false;

        document.title = doc.title;
        document.documentElement.className = doc.documentElement.className;
        const composerState = captureComposerState();
        curRoot.innerHTML = nextRoot.innerHTML;
        window.__floweraPageRenderedAt = Date.now();
        if (pushState) history.pushState({ spaUrl: finalUrl }, '', finalUrl);

        doc.querySelectorAll('body script[data-spa-exec], body > script:not([src])').forEach((oldScript) => {
          const text = oldScript.textContent || '';
          if (text.includes('__floweraSpaInit') || text.includes('FLOWERA_VAPID_PUBLIC_KEY')) return;
          const s = document.createElement('script');
          s.textContent = text;
          document.body.appendChild(s);
          s.remove();
        });

        // Freshly rendered chat list: re-apply unread badge/bold from
        // bootstrap and revalidate, so a private message that arrived
        // while on another menu shows bold + count without reload.
        if (isChatPage()) {
          window.floweraApplyBootstrapToChatList?.();
          window.floweraRefreshBootstrap?.();
          window.floweraRefreshChatList?.();
        }
        if (composerState?.focused) {
          restoreComposerState(composerState);
        } else {
          window.scrollTo(0, 0);
        }
        return true;
      }

      async function spaNavigate(url, pushState = true) {
        const mySeq = ++navSeq;
        try {
          const cached = spaCache.get(url);
          if (cached) {
            renderHtml(cached.html, cached.finalUrl, pushState);
            if ((Date.now() - cached.ts) >= ttlFor(url)) {
              fetchHtml(url).then((fresh) => {
                if (fresh && mySeq === navSeq && window.location.href === url
                    && !composerIsTyping()) {
                  renderHtml(fresh.html, fresh.finalUrl, false);
                }
              }).catch(() => {});
            }
            return;
          }
          showBootstrapSummary(url);
          const result = await fetchHtml(url);
          if (mySeq !== navSeq) return; // a newer navigation won
          if (!result || !renderHtml(result.html, result.finalUrl, pushState)) {
            window.location.href = url;
          }
        } catch (e) {
          if (mySeq === navSeq) window.location.href = url;
        }
      }

      function prefetchLink(e) {
        const link = e.target.closest('a');
        const url = isSpaLink(link);
        if (!url) return;
        if (/^\/chat\/\d+/.test(new URL(url).pathname)) return;
        const cached = spaCache.get(url);
        if (!cached || (Date.now() - cached.ts) >= ttlFor(url)) {
          fetchHtml(url, true).catch(() => {});
        }
      }

      // Idle background prefetch & persistent localStorage bootstrap cache (scoped per user)
      @auth
      const BOOTSTRAP_KEY = 'flowera_bootstrap_v1_{{ auth()->id() }}';
      try {
        const saved = localStorage.getItem(BOOTSTRAP_KEY);
        if (saved) window.__floweraBootstrap = JSON.parse(saved);
      } catch (e) {}

      // Clear user cache on logout so next user on same device never sees previous user's data
      document.addEventListener('submit', (e) => {
        const action = e.target?.action || '';
        if (action.includes('/settings') || action.includes('/token-tracker')) {
          // Next load must not render stale settings/token from cache.
          try { localStorage.removeItem(BOOTSTRAP_KEY); } catch (err) {}
          window.floweraInvalidateCache(['/settings', '/token-tracker', '/chat', '/groups', '/contacts']);
        }
        if (e.target && e.target.action && e.target.action.includes('/logout')) {
          Object.keys(localStorage).forEach((k) => {
            if (k.startsWith('flowera_bootstrap_v1_')) localStorage.removeItem(k);
          });
          // One-time recruitment API key must not survive logout.
          Object.keys(sessionStorage).forEach((k) => {
            if (k.startsWith('flowera_recruitment_once_')) sessionStorage.removeItem(k);
          });
          // Composer drafts must not leak to the next user either.
          Object.keys(localStorage).forEach((k) => {
            if (k.startsWith('flowera_draft_v1_')) localStorage.removeItem(k);
          });
          spaCache.clear();
        }
      }, true);

      window.floweraRefreshBootstrap = function () {
        return fetch('/api/bootstrap', { headers: { 'Accept': 'application/json' } })
          .then((r) => r.ok ? r.json() : null)
          .then((data) => {
            if (data) {
              window.__floweraBootstrap = data;
              try { localStorage.setItem(BOOTSTRAP_KEY, JSON.stringify(data)); } catch (e) {}
              window.floweraApplyBootstrapToChatList();
            }
            return data;
          }).catch(() => null);
      };
      // Render from phone cache first, revalidate in the background.
      window.__floweraPageRenderedAt = Date.now();
      window.floweraApplyBootstrapToChatList();
      const refreshUnreadOnReturn = () => {
        if (document.visibilityState !== 'visible') return;
        window.floweraRefreshBootstrap?.();
        window.floweraRefreshChatList?.();
      };
      document.addEventListener('visibilitychange', refreshUnreadOnReturn);
      window.addEventListener('focus', refreshUnreadOnReturn);
      window.addEventListener('pageshow', refreshUnreadOnReturn);

      const idlePrefetch = async () => {
        const data = await window.floweraRefreshBootstrap();
        // Prefetch every main menu (not just 3-4), staggered so shared
        // hosting is not hit with a burst. /admin/* is never cached.
        const menuUrls = [
          '/chat', '/chat?filter=group', '/chat?filter=favorite', '/chat?filter=unread',
          '/groups/create', '/token-tracker',
          '/settings', '/settings/profil', '/settings/akun', '/settings/privasi',
          '/settings/chat', '/settings/notifikasi', '/settings/perangkat',
          '/settings/penyimpanan', '/settings/bahasa', '/settings/bantuan',
        ];
        (data?.groups || []).slice(0, 10).forEach((g) => menuUrls.push('/groups/' + g.id));
        (data?.contacts || []).slice(0, 20).forEach((c) => menuUrls.push('/contacts/' + c.id));
        for (const path of menuUrls) {
          const full = new URL(path, window.location.origin).href;
          if (window.location.href === full) continue;
          const cached = spaCache.get(full);
          if (!cached || (Date.now() - cached.ts) >= ttlFor(full)) {
            await fetchHtml(full, true).catch(() => {});
            await new Promise((r) => setTimeout(r, 120));
          }
        }
      };
      if ('requestIdleCallback' in window) {
        requestIdleCallback(idlePrefetch, { timeout: 1500 });
      } else {
        setTimeout(idlePrefetch, 800);
      }
      @endauth

      document.addEventListener('pointerenter', prefetchLink, true);
      document.addEventListener('touchstart', prefetchLink, { passive: true, capture: true });

      document.addEventListener('click', (e) => {
        const link = e.target.closest('a');
        const url = isSpaLink(link);
        if (!url) return;

        e.preventDefault();
        spaNavigate(url, true);
      });

      window.addEventListener('popstate', (e) => {
        if (e.state?.convId && typeof window.openConversation === 'function') return;
        spaNavigate(window.location.href, false);
      });
    })();
  </script>
</body>
</html>
