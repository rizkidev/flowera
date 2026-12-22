@php
    $navUser = auth()->user();
    $isChatActive = request()->routeIs('chat.*') || request()->routeIs('groups.*') || request()->routeIs('contacts.*');
    $isAdminActive = request()->routeIs('admin.*');
    $isSettingsActive = request()->routeIs('settings.*');
    $isTrackerActive = request()->routeIs('token-tracker.*');
    $isMyMuseActive = request()->routeIs('my-muse.*');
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

<!-- Mobile Bottom Navigation Bar -->
@if(!($hideMobileBottomNav ?? false))
<nav id="mobile-bottom-nav" aria-label="Navigasi Mobile" class="lg:hidden fixed bottom-0 inset-x-0 z-30 bg-light-surface-container-lowest dark:bg-dark-surface-container-low border-t border-light-outline-variant/60 dark:border-dark-outline-variant/60 px-gutter-md pt-gutter-xs pb-[max(0.25rem,env(safe-area-inset-bottom))] flex items-center justify-around">
  <a href="{{ route('chat.index') }}" class="flex flex-col items-center gap-0.5 py-1 px-3 rounded-xl {{ $isChatActive ? 'text-light-primary font-semibold' : 'text-light-on-surface-variant dark:text-dark-on-surface-variant' }}">
    <span class="material-symbols-outlined text-[22px]">chat</span>
    <span class="text-label-sm">Chat</span>
  </a>
  <a href="{{ route('groups.create') }}" class="flex flex-col items-center gap-0.5 py-1 px-3 rounded-xl text-light-on-surface-variant dark:text-dark-on-surface-variant">
    <span class="material-symbols-outlined text-[22px]">group_add</span>
    <span class="text-label-sm">Grup</span>
  </a>
  @if($navUser && $navUser->isAdmin())
    <a href="{{ route('admin.users') }}" class="flex flex-col items-center gap-0.5 py-1 px-3 rounded-xl {{ $isAdminActive ? 'text-light-primary font-semibold' : 'text-light-on-surface-variant dark:text-dark-on-surface-variant' }}">
      <span class="material-symbols-outlined text-[22px]">admin_panel_settings</span>
      <span class="text-label-sm">Admin</span>
    </a>
  @endif
  <a href="{{ route('my-muse.index') }}" class="flex flex-col items-center gap-0.5 py-1 px-3 rounded-xl {{ $isMyMuseActive ? 'text-light-primary font-semibold' : 'text-light-on-surface-variant' }}">
    <span class="material-symbols-outlined text-[22px]">smart_toy</span>
    <span class="text-label-sm">Muse</span>
  </a>
  <a href="{{ route('token-tracker.index') }}" class="flex flex-col items-center gap-0.5 py-1 px-3 rounded-xl {{ $isTrackerActive ? 'text-light-primary font-semibold' : 'text-light-on-surface-variant dark:text-dark-on-surface-variant' }}">
    <span class="material-symbols-outlined text-[22px]">token</span>
    <span class="text-label-sm">Token</span>
  </a>
  <a href="{{ route('settings.index') }}" class="flex flex-col items-center gap-0.5 py-1 px-3 rounded-xl {{ $isSettingsActive ? 'text-light-primary font-semibold' : 'text-light-on-surface-variant dark:text-dark-on-surface-variant' }}">
    <span class="material-symbols-outlined text-[22px]">settings</span>
    <span class="text-label-sm">Pengaturan</span>
  </a>
</nav>
@endif
