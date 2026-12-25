@php
    $navUser = auth()->user();
    $isChatActive = request()->routeIs('chat.*') || request()->routeIs('groups.*') || request()->routeIs('contacts.*');
    $isAdminActive = request()->routeIs('admin.*');
    $isSettingsActive = request()->routeIs('settings.*');
    $isTrackerActive = request()->routeIs('token-tracker.*');
    $isMyMuseActive = request()->routeIs('my-muse.*');
    $isPanduanActive = request()->routeIs('panduan-muse');
    $isAplikasiActive = request()->routeIs('aplikasi');
    $isDokumentasiActive = request()->routeIs('dokumentasi-api');
    $isSupportActive = request()->routeIs('support.*') || request()->routeIs('admin.support.*');
    $unreadTotal = $totalUnreadCount ?? 0;
@endphp

<!-- Desktop Navigation Rail -->
<aside class="hidden lg:flex flex-col items-center justify-between py-gutter-lg bg-light-surface-container-low dark:bg-dark-surface-container-low border-r border-light-outline-variant/60 dark:border-dark-outline-variant/60 min-h-screen sticky top-0 h-screen">
  <div class="flex flex-col items-center gap-gutter-md w-full">
    <a href="{{ route('chat.index') }}" class="w-10 h-10 rounded-xl bg-light-surface-container-lowest dark:bg-dark-surface-container border border-light-outline-variant/60 flex items-center justify-center mb-gutter-sm shadow-sm p-1 overflow-hidden" title="FlowEra">
      <img src="{{ asset('images/icon.png') }}" alt="Logo FlowEra" class="w-full h-full object-contain">
    </a>

    <a href="{{ route('chat.index') }}" aria-label="Chat" title="Chat"
       class="relative w-11 h-11 rounded-xl flex items-center justify-center transition-colors {{ $isChatActive ? 'bg-light-secondary-container text-light-on-secondary-container dark:bg-dark-secondary-container dark:text-dark-on-secondary-container' : 'text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container dark:hover:bg-dark-surface-container' }}">
      <span class="material-symbols-outlined text-[22px]" @if($isChatActive) style="font-variation-settings: 'FILL' 1;" @endif>chat</span>
      @if($unreadTotal > 0)
        <span class="absolute -top-1 -right-1 min-w-4 h-4 px-1 rounded-full bg-light-primary text-light-on-primary text-label-sm flex items-center justify-center tabular-nums">{{ $unreadTotal }}</span>
      @endif
    </a>

    <a href="{{ route('chat.index', ['filter' => 'group']) }}" aria-label="Grup & Komunitas" title="Grup & Komunitas"
       class="w-11 h-11 rounded-xl text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container dark:hover:bg-dark-surface-container flex items-center justify-center transition-colors">
      <span class="material-symbols-outlined text-[22px]">groups</span>
    </a>

    <a href="{{ route('groups.create') }}" aria-label="Buat Grup Baru" title="Buat Grup Baru"
       class="w-11 h-11 rounded-xl text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container dark:hover:bg-dark-surface-container flex items-center justify-center transition-colors">
      <span class="material-symbols-outlined text-[22px]">group_add</span>
    </a>

    <a href="{{ route('my-muse.index') }}" aria-label="Muse Saya" title="Muse Saya"
       class="w-11 h-11 rounded-xl flex items-center justify-center transition-colors {{ $isMyMuseActive ? 'bg-light-secondary-container text-light-on-secondary-container' : 'text-light-on-surface-variant hover:bg-light-surface-container' }}">
      <span class="material-symbols-outlined text-[22px]">smart_toy</span>
    </a>

    <a href="{{ route('panduan-muse') }}" aria-label="Panduan Muse" title="Panduan menghubungkan Muse"
       class="w-11 h-11 rounded-xl flex items-center justify-center transition-colors {{ $isPanduanActive ? 'bg-light-secondary-container text-light-on-secondary-container' : 'text-light-on-surface-variant hover:bg-light-surface-container' }}">
      <span class="material-symbols-outlined text-[22px]">help</span>
    </a>

    <a href="{{ route('aplikasi') }}" aria-label="Download Aplikasi" title="Download OpenAI App"
       class="w-11 h-11 rounded-xl flex items-center justify-center transition-colors {{ $isAplikasiActive ? 'bg-light-secondary-container text-light-on-secondary-container' : 'text-light-on-surface-variant hover:bg-light-surface-container' }}">
      <span class="material-symbols-outlined text-[22px]">download</span>
    </a>

    <a href="{{ route('dokumentasi-api') }}" aria-label="Dokumentasi Integrasi API" title="Dokumentasi Integrasi API"
       class="w-11 h-11 rounded-xl flex items-center justify-center transition-colors {{ $isDokumentasiActive ? 'bg-light-secondary-container text-light-on-secondary-container' : 'text-light-on-surface-variant hover:bg-light-surface-container' }}">
      <span class="material-symbols-outlined text-[22px]">api</span>
    </a>

    <a href="{{ route('support.index') }}" aria-label="Live Chat Support" title="Live Chat Support"
       class="w-11 h-11 rounded-xl flex items-center justify-center transition-colors {{ $isSupportActive ? 'bg-light-secondary-container text-light-on-secondary-container' : 'text-light-on-surface-variant hover:bg-light-surface-container' }}">
      <span class="material-symbols-outlined text-[22px]">support_agent</span>
    </a>

    <a href="{{ route('token-tracker.index') }}" aria-label="Token Tracker" title="Token Tracker"
       class="w-11 h-11 rounded-xl flex items-center justify-center transition-colors {{ $isTrackerActive ? 'bg-light-secondary-container text-light-on-secondary-container dark:bg-dark-secondary-container dark:text-dark-on-secondary-container' : 'text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container dark:hover:bg-dark-surface-container' }}">
      <span class="material-symbols-outlined text-[22px]" @if($isTrackerActive) style="font-variation-settings: 'FILL' 1;" @endif>token</span>
    </a>
  </div>

  <div class="flex flex-col items-center gap-gutter-md w-full">
    @if($navUser && $navUser->isAdmin())
      <a href="{{ route('admin.users') }}" aria-label="Panel Admin Kontrol User" title="Panel Admin Kontrol User"
         class="relative w-11 h-11 rounded-xl flex items-center justify-center transition-colors {{ $isAdminActive ? 'bg-light-secondary-container text-light-on-secondary-container' : 'text-light-primary bg-light-primary/10 hover:bg-light-primary/20' }}">
        <span class="material-symbols-outlined text-[22px]" @if($isAdminActive) style="font-variation-settings: 'FILL' 1;" @endif>admin_panel_settings</span>
      </a>
    @endif

    <a href="{{ route('settings.index') }}" aria-label="Pengaturan" title="Pengaturan & Profil"
       class="w-11 h-11 rounded-xl flex items-center justify-center transition-colors {{ $isSettingsActive ? 'bg-light-secondary-container text-light-on-secondary-container dark:bg-dark-secondary-container dark:text-dark-on-secondary-container' : 'text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container dark:hover:bg-dark-surface-container' }}">
      <span class="material-symbols-outlined text-[22px]" @if($isSettingsActive) style="font-variation-settings: 'FILL' 1;" @endif>settings</span>
    </a>

    @if($navUser)
      <a href="{{ route('settings.index', 'profil') }}" aria-label="Profil {{ $navUser->name }}" title="{{ $navUser->name }}"
         class="w-9 h-9 rounded-full bg-light-primary text-light-on-primary flex items-center justify-center font-body text-label-md overflow-hidden relative">
        {{ $navUser->initials }}
        @if($navUser->avatar_url)
          <img data-user-avatar-id="{{ $navUser->id }}" data-avatar-state="{{ $navUser->avatar_state }}" src="{{ $navUser->avatar_url }}" alt="{{ $navUser->name }}" class="absolute inset-0 w-full h-full object-cover" onerror="this.remove()">
        @endif
      </a>
    @endif
  </div>
</aside>

<!-- Mobile Bottom Navigation Bar: 5 item utama, sisanya di Lainnya -->
@if(!($hideMobileBottomNav ?? false))
<nav id="mobile-bottom-nav" aria-label="Navigasi Mobile" class="lg:hidden fixed bottom-0 inset-x-0 z-30 bg-light-surface-container-lowest dark:bg-dark-surface-container-low border-t border-light-outline-variant/60 dark:border-dark-outline-variant/60 px-2 pt-1 pb-[max(0.25rem,env(safe-area-inset-bottom))] grid grid-cols-5 items-center">
  <a href="{{ route('chat.index') }}" class="relative flex flex-col items-center gap-0.5 py-1 rounded-xl {{ $isChatActive ? 'text-light-primary font-semibold' : 'text-light-on-surface-variant dark:text-dark-on-surface-variant' }}">
    <span class="material-symbols-outlined text-[22px]">chat</span><span class="text-label-sm">Chat</span>
    @if($unreadTotal > 0)<span class="absolute top-0 right-1/4 min-w-4 h-4 px-1 rounded-full bg-light-primary text-light-on-primary text-label-sm flex items-center justify-center">{{ $unreadTotal }}</span>@endif
  </a>
  <a href="{{ route('my-muse.index') }}" class="flex flex-col items-center gap-0.5 py-1 rounded-xl {{ $isMyMuseActive ? 'text-light-primary font-semibold' : 'text-light-on-surface-variant' }}">
    <span class="material-symbols-outlined text-[22px]">smart_toy</span><span class="text-label-sm">Muse</span>
  </a>
  <a href="{{ route('support.index') }}" class="flex flex-col items-center gap-0.5 py-1 rounded-xl {{ $isSupportActive ? 'text-light-primary font-semibold' : 'text-light-on-surface-variant' }}">
    <span class="material-symbols-outlined text-[22px]">support_agent</span><span class="text-label-sm">Support</span>
  </a>
  <a href="{{ route('token-tracker.index') }}" class="flex flex-col items-center gap-0.5 py-1 rounded-xl {{ $isTrackerActive ? 'text-light-primary font-semibold' : 'text-light-on-surface-variant dark:text-dark-on-surface-variant' }}">
    <span class="material-symbols-outlined text-[22px]">token</span><span class="text-label-sm">Token</span>
  </a>
  <div class="relative">
    <button type="button" id="mobile-more-btn" aria-haspopup="true" aria-expanded="false" class="w-full flex flex-col items-center gap-0.5 py-1 rounded-xl {{ ($isPanduanActive || $isAplikasiActive || $isSettingsActive || $isAdminActive) ? 'text-light-primary font-semibold' : 'text-light-on-surface-variant dark:text-dark-on-surface-variant' }}">
      <span class="material-symbols-outlined text-[22px]">more_horiz</span><span class="text-label-sm">Lainnya</span>
    </button>
    <div id="mobile-more-menu" class="hidden absolute bottom-full right-0 mb-2 w-52 rounded-2xl border border-light-outline-variant/60 dark:border-dark-outline-variant/60 bg-light-surface-container-lowest dark:bg-dark-surface-container-low shadow-xl p-2 z-40">
      <a href="{{ route('groups.create') }}" class="flex items-center gap-3 px-3 py-2.5 rounded-xl hover:bg-light-surface-container dark:hover:bg-dark-surface-container"><span class="material-symbols-outlined text-[20px]">group_add</span>Buat Grup</a>
      <a href="{{ route('panduan-muse') }}" class="flex items-center gap-3 px-3 py-2.5 rounded-xl hover:bg-light-surface-container dark:hover:bg-dark-surface-container"><span class="material-symbols-outlined text-[20px]">help</span>Panduan Muse</a>
      <a href="{{ route('aplikasi') }}" class="flex items-center gap-3 px-3 py-2.5 rounded-xl hover:bg-light-surface-container dark:hover:bg-dark-surface-container"><span class="material-symbols-outlined text-[20px]">download</span>Aplikasi</a>
      <a href="{{ route('dokumentasi-api') }}" class="flex items-center gap-3 px-3 py-2.5 rounded-xl hover:bg-light-surface-container dark:hover:bg-dark-surface-container"><span class="material-symbols-outlined text-[20px]">api</span>Dokumentasi API</a>
      @if($navUser && $navUser->isAdmin())
      <a href="{{ route('admin.users') }}" class="flex items-center gap-3 px-3 py-2.5 rounded-xl hover:bg-light-surface-container dark:hover:bg-dark-surface-container"><span class="material-symbols-outlined text-[20px]">admin_panel_settings</span>Admin</a>
      <a href="{{ route('admin.support.index') }}" class="flex items-center gap-3 px-3 py-2.5 rounded-xl hover:bg-light-surface-container dark:hover:bg-dark-surface-container"><span class="material-symbols-outlined text-[20px]">support_agent</span>Inbox Support</a>
      @endif
      <a href="{{ route('settings.index') }}" class="flex items-center gap-3 px-3 py-2.5 rounded-xl hover:bg-light-surface-container dark:hover:bg-dark-surface-container"><span class="material-symbols-outlined text-[20px]">settings</span>Pengaturan</a>
    </div>
  </div>
</nav>
<script>
(function(){var b=document.getElementById('mobile-more-btn'),m=document.getElementById('mobile-more-menu');if(!b||!m)return;b.addEventListener('click',function(e){e.stopPropagation();var open=m.classList.toggle('hidden')===false;b.setAttribute('aria-expanded',open?'true':'false');});document.addEventListener('click',function(e){if(!m.contains(e.target)){m.classList.add('hidden');b.setAttribute('aria-expanded','false');}});})();
</script>
@endif
