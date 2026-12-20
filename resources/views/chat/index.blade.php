@extends('layouts.app')
@section('title', 'FlowEra — Chat Utama')

@push('head')
  <script src="https://js.pusher.com/8.4.0/pusher.min.js"></script>
@endpush

@section('content')
@php
    $hideMobileBottomNav = $isRoomRoute;
@endphp

<div class="min-h-screen w-full grid grid-cols-1 lg:grid-cols-[64px_360px_1fr] bg-light-surface-container-lowest dark:bg-dark-surface">
  @include('partials.nav-rail', ['totalUnreadCount' => $totalUnreadCount, 'hideMobileBottomNav' => $hideMobileBottomNav])

  <!-- 2. Left Pane: Chat List -->
  <section data-chat-filter="{{ $filter }}" class="{{ $isRoomRoute ? 'hidden lg:flex' : 'flex pb-16 lg:pb-0' }} flex-col border-r border-light-outline-variant/60 dark:border-dark-outline-variant/60 bg-light-surface-container-lowest dark:bg-dark-surface-container-low min-h-screen">
    <!-- Header -->
    <header class="px-gutter-lg pt-gutter-lg pb-gutter-md flex items-center justify-between">
      <div class="flex items-center gap-gutter-sm">
        <h1 class="sr-only font-headline text-headline-md">FlowEra</h1>
        <img src="{{ asset('images/text-logo.png') }}" alt="FLOWERA — FlowEra" class="h-8 w-auto object-contain">
        @if($user->isAdmin())
          <span id="pusher-debug-badge" class="px-2 py-0.5 rounded-full bg-light-surface-container text-light-on-surface-variant text-label-sm font-mono">WS: ...</span>
        @endif
      </div>

      <div class="flex items-center gap-gutter-xs relative">
        <button id="pwa-trigger-btn" type="button" aria-label="Info PWA" title="Aplikasi PWA"
                class="w-9 h-9 rounded-full text-light-primary hover:bg-light-surface-container dark:hover:bg-dark-surface-container flex items-center justify-center transition-colors cursor-pointer">
          <span class="material-symbols-outlined text-[20px]">install_desktop</span>
        </button>

        <button id="new-chat-btn" type="button" aria-label="Chat baru" title="Chat baru"
                class="w-9 h-9 rounded-full text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container dark:hover:bg-dark-surface-container flex items-center justify-center transition-colors cursor-pointer">
          <span class="material-symbols-outlined text-[21px]">add_comment</span>
        </button>

        <button id="list-menu-btn" type="button" aria-label="Menu lainnya" aria-expanded="false"
                class="w-9 h-9 rounded-full text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container dark:hover:bg-dark-surface-container flex items-center justify-center transition-colors cursor-pointer">
          <span class="material-symbols-outlined text-[21px]">more_vert</span>
        </button>

        <div id="list-dropdown" hidden class="absolute right-0 top-11 w-56 rounded-lg bg-light-surface-container-lowest dark:bg-dark-surface-container border border-light-outline-variant dark:border-dark-outline-variant shadow-lg py-gutter-sm z-30">
          <a href="{{ route('groups.create') }}" class="w-full px-gutter-lg py-gutter-sm text-left text-body-md text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-low dark:hover:bg-dark-surface-container-high flex items-center gap-gutter-md">
            <span class="material-symbols-outlined text-[18px] text-light-on-surface-variant">group_add</span>
            <span>Grup baru</span>
          </a>
          <button type="button" onclick="document.getElementById('starred-modal').removeAttribute('hidden'); document.getElementById('list-dropdown').setAttribute('hidden','');"
                  class="w-full px-gutter-lg py-gutter-sm text-left text-body-md text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-low dark:hover:bg-dark-surface-container-high flex items-center gap-gutter-md cursor-pointer">
            <span class="material-symbols-outlined text-[18px] text-light-on-surface-variant">star</span>
            <span>Pesan berbintang</span>
          </button>
          <a href="{{ route('settings.index', 'perangkat') }}" class="w-full px-gutter-lg py-gutter-sm text-left text-body-md text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-low dark:hover:bg-dark-surface-container-high flex items-center gap-gutter-md">
            <span class="material-symbols-outlined text-[18px] text-light-on-surface-variant">devices</span>
            <span>Perangkat tertaut</span>
          </a>
          <div class="my-gutter-xs border-t border-light-outline-variant/60"></div>
          @if($user->isAdmin())
            <a href="{{ route('admin.users') }}" class="w-full px-gutter-lg py-gutter-sm text-left text-body-md text-light-primary hover:bg-light-surface-container-low flex items-center gap-gutter-md">
              <span class="material-symbols-outlined text-[18px]">admin_panel_settings</span>
              <span>Panel Admin User</span>
            </a>
          @endif
          <a href="{{ route('settings.index') }}" class="w-full px-gutter-lg py-gutter-sm text-left text-body-md text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-low flex items-center gap-gutter-md">
            <span class="material-symbols-outlined text-[18px] text-light-on-surface-variant">settings</span>
            <span>Pengaturan</span>
          </a>
          <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="w-full px-gutter-lg py-gutter-sm text-left text-body-md text-light-error hover:bg-light-error-container/40 flex items-center gap-gutter-md cursor-pointer">
              <span class="material-symbols-outlined text-[18px]">logout</span>
              <span>Keluar</span>
            </button>
          </form>
        </div>
      </div>
    </header>

    <!-- PWA Install Banner -->
    <div id="pwa-banner" class="mx-gutter-lg mb-gutter-md px-gutter-md py-gutter-sm rounded-lg bg-light-secondary-container/70 dark:bg-dark-secondary-container/50 border border-light-primary/20 flex items-center justify-between gap-gutter-sm">
      <div class="flex items-center gap-gutter-sm min-w-0">
        <span class="material-symbols-outlined text-[20px] text-light-primary dark:text-dark-primary shrink-0">install_desktop</span>
        <div class="min-w-0">
          <p class="text-label-md text-light-on-secondary-container dark:text-dark-on-secondary-container">Pasang FlowEra PWA</p>
          <p class="text-body-sm text-light-on-surface-variant dark:text-dark-on-surface-variant truncate">Akses instan &amp; notifikasi desktop</p>
        </div>
      </div>
      <div class="flex items-center gap-gutter-xs shrink-0">
        <button id="pwa-install-action" type="button" class="px-gutter-md py-1 rounded-full bg-light-primary text-light-on-primary text-label-md hover:bg-light-primary-container transition-colors cursor-pointer">Pasang</button>
        <button id="close-pwa-btn" type="button" aria-label="Tutup banner PWA" class="w-6 h-6 rounded-full text-light-on-surface-variant hover:bg-light-surface-container flex items-center justify-center cursor-pointer">
          <span class="material-symbols-outlined text-[16px]">close</span>
        </button>
      </div>
    </div>

    <!-- Search Bar -->
    <form method="GET" action="{{ route('chat.index') }}" class="px-gutter-lg mb-gutter-md">
      <input type="hidden" name="filter" value="{{ $filter }}">
      <div class="relative flex items-center">
        <span aria-hidden="true" class="material-symbols-outlined text-[20px] text-light-on-surface-variant absolute left-gutter-lg pointer-events-none">search</span>
        <input id="chat-list-search" type="search" name="search" value="{{ $search }}" placeholder="Cari atau mulai chat baru"
               class="w-full pl-11 pr-gutter-lg py-gutter-sm rounded-full bg-light-surface-container-low dark:bg-dark-surface-container border border-transparent text-body-md text-light-on-surface dark:text-dark-on-surface placeholder:text-light-on-surface-variant focus:bg-light-surface-container-lowest focus:border-light-primary focus:ring-2 focus:ring-light-primary/20 outline-none transition-colors">
      </div>
    </form>

    <!-- Filter Chips -->
    <div class="px-gutter-lg pb-gutter-md flex items-center gap-gutter-sm overflow-x-auto">
      @foreach(['all' => 'Semua', 'unread' => 'Belum dibaca', 'favorite' => 'Favorit', 'group' => 'Grup'] as $key => $label)
        <a href="{{ route('chat.index', ['filter' => $key, 'search' => $search]) }}"
           class="inline-flex items-center justify-center px-gutter-md py-gutter-xs rounded-full shrink-0 text-label-md transition-colors {{ $filter === $key ? 'bg-light-secondary-container text-light-on-secondary-container dark:bg-dark-secondary-container dark:text-dark-on-secondary-container' : 'bg-light-surface-container dark:bg-dark-surface-container text-light-on-surface-variant dark:text-dark-on-surface-variant hover:bg-light-surface-container-high' }}">
          {{ $label }}
        </a>
      @endforeach
    </div>

    <!-- Diarsipkan Row (hidden when nothing is archived, so an
         accidental tap cannot trap the user in an empty archive) -->
    @if($archivedCount > 0 || $filter === 'archived')
    <a href="{{ route('chat.index', ['filter' => $filter === 'archived' ? 'all' : 'archived']) }}"
       class="px-gutter-lg py-gutter-md flex items-center justify-between hover:bg-light-surface-container-low/70 dark:hover:bg-dark-surface-container/60 transition-colors border-b border-light-outline-variant/40 {{ $filter === 'archived' ? 'bg-light-surface-container-low dark:bg-dark-surface-container' : '' }}">
      <div class="flex items-center gap-gutter-lg">
        <span class="material-symbols-outlined text-[20px] text-light-primary ml-gutter-sm">archive</span>
        <span class="text-label-lg text-light-on-surface dark:text-dark-on-surface">{{ $filter === 'archived' ? 'Kembali dari Arsip' : 'Diarsipkan' }}</span>
      </div>
      <span class="text-label-md text-light-primary tabular-nums">{{ $archivedCount }}</span>
    </a>
    @endif

    <!-- Chat List Items -->
    <div id="chat-list-items" class="flex-1 divide-y divide-light-outline-variant/40 dark:divide-dark-outline-variant/40 overflow-y-auto">
      @forelse($conversations as $conv)
        @php
            $isActive = $activeConversation && $activeConversation->id === $conv->id;
            $other = $conv->otherParticipant($user->id);
            $isOnline = $conv->isGroup()
                ? $conv->participants->where('id', '!=', $user->id)->where('is_online', true)->isNotEmpty()
                : ($other?->is_online ?? false);
            $unread = (int) $conv->pivot->unread_count;
            $mentionUnread = (int) ($conv->pivot->mention_unread_count ?? 0);
            $lastMsg = $conv->latestMessage;
            $lastTime = $lastMsg?->created_at?->isToday()
                ? $lastMsg->created_at->format('H.i')
                : ($lastMsg?->created_at?->isYesterday() ? 'Kemarin' : $lastMsg?->created_at?->format('d/m'));
        @endphp
        <a href="{{ route('chat.show', $conv) }}"
           data-conv-id="{{ $conv->id }}" data-unread-count="{{ $unread }}" data-mention-unread-count="{{ $mentionUnread }}"
           data-last-message-id="{{ $lastMsg?->id }}" data-last-sender-id="{{ $lastMsg?->sender_id }}"
           onclick="return openConversation(event, {{ $conv->id }}, '{{ route('chat.show', $conv) }}')"
           class="chat-list-item w-full px-gutter-lg py-gutter-md flex items-center gap-gutter-md text-left transition-colors {{ $isActive ? 'bg-light-surface-container-low dark:bg-dark-surface-container' : 'hover:bg-light-surface-container-low/60 dark:hover:bg-dark-surface-container/40' }}">
          <div class="relative shrink-0">
@include('partials.avatar', ['url' => $conv->displayAvatarUrlFor($user->id), 'user_id' => $conv->displayAvatarUserIdFor($user->id), 'state' => $conv->displayAvatarStateFor($user->id), 'initials' => $conv->displayInitialsFor($user->id), 'alt' => $conv->displayNameFor($user->id), 'class' => 'w-12 h-12 text-title-md', 'tone' => $conv->isGroup() ? 'bg-light-primary-container text-light-on-primary' : 'bg-light-secondary-container text-light-on-secondary-container'])
            <span data-online-dot @if(! $conv->isGroup() && $other) data-online-user-id="{{ $other->id }}" @endif
                  class="absolute bottom-0 right-0 w-3.5 h-3.5 rounded-full bg-success border-2 border-light-surface-container-lowest {{ $isOnline ? '' : 'hidden' }}"></span>
          </div>
          <div class="flex-1 min-w-0">
            <div class="flex items-center justify-between gap-gutter-sm">
              <span data-chat-name class="text-title-md text-light-on-surface dark:text-dark-on-surface truncate {{ $unread > 0 ? 'font-bold' : '' }}">{{ $conv->displayNameFor($user->id) }}</span>
              <span data-last-time class="text-body-sm {{ $unread > 0 ? 'text-light-primary font-semibold' : 'text-light-on-surface-variant' }} tabular-nums shrink-0">{{ $lastTime }}</span>
            </div>
            <div class="flex items-center justify-between gap-gutter-sm mt-0.5">
              <p data-last-preview-wrap class="text-body-md {{ $unread > 0 ? 'text-light-on-surface dark:text-dark-on-surface font-semibold' : 'text-light-on-surface-variant dark:text-dark-on-surface-variant' }} truncate flex items-center gap-1">
                @if($lastMsg && $lastMsg->sender_id === $user->id)
                  @php $tickState = $lastMsg->read_at ? 'read' : (($lastMsg->delivered_at ?? null) ? 'delivered' : 'sent'); @endphp
                  <span data-list-tick data-receipt-state="{{ $tickState }}" class="material-symbols-outlined text-[16px] {{ $tickState === 'read' ? 'text-[#53BDEB]' : 'text-light-on-surface-variant' }} shrink-0" title="{{ $tickState === 'read' ? 'Dibaca' : ($tickState === 'delivered' ? 'Sampai ke perangkat' : 'Terkirim') }}">{{ $tickState === 'sent' ? 'done' : 'done_all' }}</span>
                @else
                  <span data-list-tick hidden class="material-symbols-outlined text-[16px] text-light-on-surface-variant shrink-0">done</span>
                @endif
                <span data-last-preview class="truncate">
                  @if($lastMsg)
                    @if($conv->isGroup() && $lastMsg->sender_id !== $user->id)
                      {{ explode(' ', $lastMsg->sender->name)[0] }}:
                    @endif
                    {{ $lastMsg->body ?? ($lastMsg->attachment_name ? '📎 ' . $lastMsg->attachment_name : 'Mulai obrolan') }}
                  @else
                    Belum ada pesan
                  @endif
                </span>
              </p>
              <div data-unread-wrap class="flex items-center gap-1 shrink-0">
                @if($conv->pivot->is_muted)
                  <span class="material-symbols-outlined text-[15px] text-light-on-surface-variant">volume_off</span>
                @endif
                @if($mentionUnread > 0)
                  <span data-mention-badge title="Anda disebut dalam {{ $mentionUnread }} pesan" class="min-w-[20px] h-5 px-1.5 rounded-full bg-light-error-container text-light-on-error-container text-label-md font-bold flex items-center justify-center">{{ '@' . ($mentionUnread > 1 ? $mentionUnread : '') }}</span>
                @endif
                @if($unread > 0)
                  <span data-unread-badge class="min-w-[20px] h-5 px-1.5 rounded-full bg-light-primary-container text-light-on-primary text-label-md flex items-center justify-center tabular-nums">{{ $unread }}</span>
                @endif
              </div>
            </div>
          </div>
        </a>
      @empty
        <div data-empty-chat-list class="p-gutter-xl text-center text-body-md text-light-on-surface-variant">
          Tidak ada obrolan ditemukan.
        </div>
      @endforelse
    </div>
  </section>

  <!-- 3. Right Pane: Active Chat Conversation -->
  <main id="chat-room-main" @if($isRoomRoute) style="z-index:40" @endif class="{{ $isRoomRoute ? 'fixed inset-0 z-40 flex lg:static lg:z-auto lg:relative' : 'hidden lg:flex lg:relative' }} flex-col bg-light-surface-container-low dark:bg-dark-surface lg:h-screen overflow-hidden">
    @if($activeConversation)
      @php
          $otherUser = $activeConversation->otherParticipant($user->id);
          $headerLink = $activeConversation->isGroup()
              ? route('groups.show', $activeConversation)
              : ($otherUser ? route('contacts.show', $otherUser) : '#');
          $onlineCount = $activeConversation->participants->where('is_online', true)->count();
      @endphp

      <!-- Chat Header -->
      <header class="px-gutter-md lg:px-gutter-xl py-gutter-md bg-light-surface-container-lowest dark:bg-dark-surface-container-low border-b border-light-outline-variant/60 dark:border-dark-outline-variant/60 flex items-center justify-between sticky top-0 z-20">
        <div class="flex items-center gap-gutter-sm min-w-0">
          <a href="{{ route('chat.index') }}" aria-label="Kembali ke daftar chat" class="lg:hidden w-9 h-9 rounded-full text-light-on-surface hover:bg-light-surface-container flex items-center justify-center shrink-0">
            <span class="material-symbols-outlined text-[22px]">arrow_back</span>
          </a>
          <a id="chat-header-link" href="{{ $headerLink }}" class="flex items-center gap-gutter-md hover:opacity-85 transition-opacity min-w-0">
<span id="chat-header-avatar">@include('partials.avatar', ['url' => $activeConversation->displayAvatarUrlFor($user->id), 'user_id' => $activeConversation->displayAvatarUserIdFor($user->id), 'state' => $activeConversation->displayAvatarStateFor($user->id), 'initials' => $activeConversation->displayInitialsFor($user->id), 'alt' => $activeConversation->displayNameFor($user->id), 'class' => 'w-10 h-10 text-title-md', 'tone' => $activeConversation->isGroup() ? 'bg-light-primary-container text-light-on-primary' : 'bg-light-secondary-container text-light-on-secondary-container'])</span>
            <div class="min-w-0">
              <h2 id="chat-header-name" class="text-title-md text-light-on-surface dark:text-dark-on-surface truncate">{{ $activeConversation->displayNameFor($user->id) }}</h2>
              <p id="chat-header-subtitle" @if($otherUser && ! $activeConversation->isGroup()) data-presence-user-id="{{ $otherUser->id }}" @endif class="text-body-sm text-light-on-surface-variant truncate">
                @if($activeConversation->isGroup())
                  {{ $activeConversation->participants->count() }} anggota • <span class="text-success font-semibold">{{ $onlineCount }} online • klik info grup</span>
                @elseif($otherUser)
                  @if($otherUser->is_online)
                    <span class="text-success font-semibold">online • klik info kontak</span>
                  @else
                    terakhir dilihat {{ $otherUser->last_seen_at?->diffForHumans() ?? 'baru saja' }}
                  @endif
                @endif
              </p>
            </div>
          </a>
        </div>

        <div class="flex items-center gap-gutter-xs lg:gap-gutter-sm relative shrink-0">
          <a id="chat-info-btn" href="{{ $headerLink }}" class="hidden sm:inline-flex items-center gap-gutter-xs px-gutter-md py-gutter-xs rounded-full bg-light-secondary-container text-light-on-secondary-container text-label-md hover:bg-light-surface-variant transition-colors">
            <span class="material-symbols-outlined text-[16px]">info</span>
            <span id="chat-info-label">{{ $activeConversation->isGroup() ? 'Info Grup' : 'Info Kontak' }}</span>
          </a>
          <button id="chat-video-btn" type="button" onclick="openCallModal('Video Call', document.getElementById('chat-header-name').textContent)" aria-label="Panggilan video" class="w-9 h-9 rounded-full text-light-on-surface-variant hover:bg-light-surface-container flex items-center justify-center cursor-pointer">
            <span class="material-symbols-outlined text-[20px]">videocam</span>
          </button>
          <button id="chat-audio-btn" type="button" onclick="openCallModal('Panggilan Suara', document.getElementById('chat-header-name').textContent)" aria-label="Panggilan suara" class="w-9 h-9 rounded-full text-light-on-surface-variant hover:bg-light-surface-container flex items-center justify-center cursor-pointer">
            <span class="material-symbols-outlined text-[20px]">call</span>
          </button>
          <button type="button" onclick="document.getElementById('in-chat-search').toggleAttribute('hidden')" aria-label="Cari dalam obrolan" class="w-9 h-9 rounded-full text-light-on-surface-variant hover:bg-light-surface-container flex items-center justify-center cursor-pointer">
            <span class="material-symbols-outlined text-[20px]">search</span>
          </button>
          <button id="room-menu-btn" type="button" aria-label="Menu obrolan" class="w-9 h-9 rounded-full text-light-on-surface-variant hover:bg-light-surface-container flex items-center justify-center cursor-pointer">
            <span class="material-symbols-outlined text-[20px]">more_vert</span>
          </button>

          <div id="room-dropdown" hidden class="absolute right-0 top-11 w-52 rounded-lg bg-light-surface-container-lowest dark:bg-dark-surface-container border border-light-outline-variant shadow-lg py-gutter-sm z-30">
            <a id="chat-menu-info-link" href="{{ $headerLink }}" class="block w-full px-gutter-lg py-gutter-sm text-left text-body-md text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-low">
              {{ $activeConversation->isGroup() ? 'Info grup' : 'Info kontak' }}
            </a>
            <form id="chat-mute-form" method="POST" action="{{ route('chat.mute', $activeConversation) }}">
              @csrf
              <button id="chat-mute-label" type="submit" class="w-full px-gutter-lg py-gutter-sm text-left text-body-md text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-low cursor-pointer">
                {{ $activeParticipant?->is_muted ? 'Bunyikan notifikasi' : 'Bisukan notifikasi' }}
              </button>
            </form>
            <form id="chat-favorite-form" method="POST" action="{{ route('chat.favorite', $activeConversation) }}">
              @csrf
              <button id="chat-favorite-label" type="submit" class="w-full px-gutter-lg py-gutter-sm text-left text-body-md text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-low cursor-pointer">
                {{ $activeParticipant?->is_favorite ? 'Hapus dari favorit' : 'Tambah ke favorit' }}
              </button>
            </form>
            <form id="chat-archive-form" method="POST" action="{{ route('chat.archive', $activeConversation) }}">
              @csrf
              <button id="chat-archive-label" type="submit" class="w-full px-gutter-lg py-gutter-sm text-left text-body-md text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-low cursor-pointer">
                {{ $activeParticipant?->is_archived ? 'Keluarkan dari arsip' : 'Arsipkan chat' }}
              </button>
            </form>
            <form id="chat-unread-form" method="POST" action="{{ route('chat.unread', $activeConversation) }}">
              @csrf
              <button type="submit" class="w-full px-gutter-lg py-gutter-sm text-left text-body-md text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container-low cursor-pointer">
                Tandai belum dibaca
              </button>
            </form>
            <form id="chat-clear-form" method="POST" action="{{ route('chat.clear', $activeConversation) }}" onsubmit="return confirm('Bersihkan semua pesan di obrolan ini?')">
              @csrf
              <button type="submit" class="w-full px-gutter-lg py-gutter-sm text-left text-body-md text-light-error hover:bg-light-error-container/30 cursor-pointer">
                Bersihkan chat
              </button>
            </form>
            <form id="chat-delete-form" method="POST" action="{{ route('chat.destroy', $activeConversation) }}" onsubmit="return confirm('Hapus obrolan ini dari daftar chat Anda?')">
              @csrf @method('DELETE')
              <button type="submit" class="w-full px-gutter-lg py-gutter-sm text-left text-body-md text-light-error hover:bg-light-error-container/30 cursor-pointer font-semibold">
                Hapus chat
              </button>
            </form>
          </div>
        </div>
      </header>

      <!-- In-chat Search Bar (Real-time Highlight + Prev/Next) -->
      <div id="in-chat-search" hidden
           class="px-gutter-md lg:px-gutter-xl py-gutter-sm bg-light-surface-container-lowest dark:bg-dark-surface-container border-b border-light-outline-variant/60 flex items-center gap-gutter-sm shrink-0">
        <div class="relative flex-1 flex items-center">
          <span class="material-symbols-outlined text-[18px] text-light-on-surface-variant absolute left-3 pointer-events-none">search</span>
          <input id="in-chat-search-input" type="search" placeholder="Cari kata dalam obrolan..." autocomplete="off"
                 class="w-full pl-9 pr-3 py-1.5 rounded-full bg-light-surface-container-low dark:bg-dark-surface border border-light-outline-variant text-body-sm outline-none focus:border-light-primary">
        </div>
        <span id="in-chat-search-count" class="text-label-sm text-light-on-surface-variant tabular-nums shrink-0 min-w-[36px] text-center">0/0</span>
        <button type="button" onclick="window.jumpChatSearch(-1)" aria-label="Hasil sebelumnya" title="Cari ke atas"
                class="w-8 h-8 rounded-full hover:bg-light-surface-container flex items-center justify-center cursor-pointer shrink-0">
          <span class="material-symbols-outlined text-[20px]">keyboard_arrow_up</span>
        </button>
        <button type="button" onclick="window.jumpChatSearch(1)" aria-label="Hasil berikutnya" title="Cari ke bawah"
                class="w-8 h-8 rounded-full hover:bg-light-surface-container flex items-center justify-center cursor-pointer shrink-0">
          <span class="material-symbols-outlined text-[20px]">keyboard_arrow_down</span>
        </button>
        <button type="button" onclick="window.closeChatSearch()" aria-label="Tutup pencarian"
                class="w-8 h-8 rounded-full hover:bg-light-surface-container flex items-center justify-center cursor-pointer shrink-0">
          <span class="material-symbols-outlined text-[18px]">close</span>
        </button>
      </div>

      <!-- Pop-up Notification Toast (Real-Time Push Simulation) -->
      <div id="popup-notification" hidden class="absolute top-20 right-4 lg:right-6 w-80 max-w-[calc(100vw-2rem)] rounded-lg bg-light-surface-container-lowest dark:bg-dark-surface-container border border-light-primary/25 shadow-lg p-gutter-md z-20 transition-all duration-200 select-none cursor-grab active:cursor-grabbing">
        <div class="flex items-start gap-gutter-md">
          <div class="w-9 h-9 rounded-full bg-light-primary-container text-light-on-primary flex items-center justify-center shrink-0">
            <span class="material-symbols-outlined text-[18px]">notifications_active</span>
          </div>
          <div class="flex-1 min-w-0">
            <div class="flex items-center justify-between gap-2">
              <span id="toast-sender" class="text-label-md text-light-primary">Pesan Baru</span>
              <span id="toast-time" class="text-body-sm text-light-on-surface-variant tabular-nums">Baru saja</span>
            </div>
            <p id="toast-body" class="text-body-sm text-light-on-surface dark:text-dark-on-surface mt-1 truncate"></p>
            <div class="flex items-center gap-gutter-sm mt-gutter-sm">
              <a id="toast-link" href="#" class="px-gutter-md py-1 rounded-full bg-light-primary text-light-on-primary text-label-md hover:bg-light-primary-container">Buka chat</a>
              <button type="button" onclick="document.getElementById('popup-notification').setAttribute('hidden','')" class="px-gutter-md py-1 rounded-full bg-light-surface-container text-light-on-surface-variant text-label-md cursor-pointer">Tutup</button>
            </div>
          </div>
        </div>
      </div>

      <!-- Messages Feed -->
      <div id="messages-feed" class="flex-1 min-h-0 min-w-0 px-gutter-md lg:px-gutter-xl py-gutter-xl flex flex-col gap-gutter-md overflow-y-auto overflow-x-hidden">
        <div class="self-center px-gutter-md py-gutter-xs rounded-full bg-light-surface-container-lowest dark:bg-dark-surface-container border border-light-outline-variant/50 text-label-md text-light-on-surface-variant shadow-sm">
          Hari ini
        </div>

        @php $seenAlbums = []; @endphp
        @foreach($messages as $msg)
          @php
              $isMine = $msg->sender_id === $user->id;
              $isStarred = $msg->starredBy->contains('id', $user->id);
              // WhatsApp album: render siblings once as one grid
              // bubble; later siblings in the window are skipped.
              $albumSiblings = ($msg->album_id ?? null)
                  ? \App\Services\MessageAlbum::siblings($msg)->filter(fn ($m) => $m->attachment_path && ! $m->attachmentExpired())->values()
                  : collect();
              $isAlbum = $albumSiblings->count() > 1;
              if ($isAlbum && isset($seenAlbums[$msg->album_id])) {
                  continue;
              }
              if ($isAlbum) {
                  $seenAlbums[$msg->album_id] = true;
              }
              $albumFirst = $isAlbum ? $albumSiblings->first() : $msg;
              $albumItems = $albumSiblings->map(fn ($m) => [
                  'id' => $m->id,
                  'url' => url('/media/' . $m->attachment_path),
                  'name' => $m->attachment_name,
                  'type' => $m->attachment_type,
                  'size' => $m->attachment_size,
                  'position' => $m->album_position,
              ]);
          @endphp
          <div data-message-id="{{ $msg->id }}"
               @if($isAlbum) data-album-id="{{ $msg->album_id }}" data-album-items="{{ json_encode($albumItems) }}" @endif
               data-reply-sender="{{ $isMine ? 'Anda' : $msg->sender->name }}"
               data-reply-text="{{ Str::limit($albumFirst->body ?? $msg->body ?? ($msg->attachment_name ?? 'Lampiran'), 120) }}"
               class="group relative max-w-[85%] lg:max-w-lg rounded-lg px-gutter-lg py-gutter-md shadow-sm {{ $isMine ? 'self-end bg-light-primary-container text-light-on-primary rounded-tr-sm' : 'self-start bg-light-surface-container-lowest dark:bg-dark-surface-container text-light-on-surface dark:text-dark-on-surface rounded-tl-sm border border-light-outline-variant/40 dark:border-dark-outline-variant/40' }}">
@if(!$isMine && $activeConversation->isGroup())
              <div class="flex items-center gap-1.5 mb-1">
                <button type="button" data-user-info-id="{{ $msg->sender->id }}" title="Info {{ $msg->sender->name }}"
                        onclick="window.openUserInfo({{ $msg->sender->id }})"
                        class="shrink-0 rounded-full cursor-pointer hover:opacity-80 transition-opacity">
                  @include('partials.avatar', ['url' => $msg->sender->avatar_url, 'user_id' => $msg->sender->id, 'state' => $msg->sender->avatar_state, 'initials' => $msg->sender->initials, 'alt' => $msg->sender->name, 'class' => 'w-5 h-5 text-[9px]'])
                </button>
                <button type="button" data-private-user-id="{{ $msg->sender->id }}" title="Chat private dengan {{ $msg->sender->name }}"
                        onclick="window.openPrivateChat({{ $msg->sender->id }})"
                        class="text-label-md text-light-primary dark:text-dark-primary text-left cursor-pointer hover:underline">{{ $msg->sender->name }}</button>
              </div>
            @endif

            @if($albumFirst->replyTo ?? $msg->replyTo)
              @php $msgReplyTo = $albumFirst->replyTo ?? $msg->replyTo; @endphp
              <div role="button" tabindex="0" data-reply-quote="{{ $msgReplyTo->id }}" title="Lihat pesan asal"
                      class="block px-gutter-md py-gutter-sm mb-gutter-sm rounded {{ $isMine ? 'bg-black/15 border-l-4 border-white/70' : 'bg-light-surface-container-low dark:bg-dark-surface-container-high border-l-4 border-light-primary' }}">
                <p class="text-label-md {{ $isMine ? 'text-white' : 'text-light-primary' }}">
                  {{ $msgReplyTo->sender_id === $user->id ? 'Anda' : $msgReplyTo->sender->name }}
                </p>
                <p class="text-body-sm {{ $isMine ? 'text-white/80' : 'text-light-on-surface-variant' }} truncate">{!! \App\Services\MessageMentions::linkifyHtml($msgReplyTo->body ?? ($msgReplyTo->attachment_name ?? 'Lampiran')) !!}</p>
              </div>
            @endif

            @if($isAlbum)
              <div data-album-grid class="mb-2 grid grid-cols-2 gap-1 w-[280px] max-w-full">
                @foreach($albumItems->take(4) as $tileIndex => $tile)
                  @php
                    $tileIsImage = str_starts_with((string) $tile['type'], 'image/');
                    $tileIsVideo = str_starts_with((string) $tile['type'], 'video/');
                    $extraCount = $albumItems->count() - 4;
                  @endphp
                  <div class="relative aspect-square rounded-lg overflow-hidden bg-black/80 {{ $albumItems->count() === 3 && $tileIndex === 0 ? 'row-span-2 aspect-auto' : '' }}">
                    @if($tileIsImage || $tileIsVideo)
                      <button type="button" data-album-tile="{{ $tileIndex }}" class="block w-full h-full cursor-pointer">
                        @if($tileIsImage)
                          <img src="{{ $tile['url'] }}" alt="{{ $tile['name'] }}" loading="lazy" class="w-full h-full object-cover">
                        @else
                          <video muted playsinline preload="metadata" class="w-full h-full object-cover"><source src="{{ $tile['url'] }}" type="{{ $tile['type'] }}"></video>
                          <span class="absolute inset-0 flex items-center justify-center text-white"><span class="material-symbols-outlined text-[34px] drop-shadow">play_circle</span></span>
                        @endif
                        @if($tileIndex === 3 && $extraCount > 0)
                          <span class="absolute inset-0 bg-black/55 text-white flex items-center justify-center text-title-lg font-semibold">+{{ $extraCount }}</span>
                        @endif
                      </button>
                    @else
                      <a href="{{ $tile['url'] }}" download="{{ $tile['name'] }}" class="flex flex-col items-center justify-center gap-1 w-full h-full px-2 text-center {{ $isMine ? 'bg-black/15 text-white' : 'bg-light-surface-container-low text-light-on-surface' }}">
                        <span class="material-symbols-outlined text-[26px]">description</span>
                        <span class="text-label-sm truncate w-full">{{ $tile['name'] }}</span>
                      </a>
                    @endif
                  </div>
                @endforeach
              </div>
            @elseif($msg->attachmentExpired() && ! $msg->deleted_for_everyone_at)
              <div class="mb-2 flex items-center gap-3 px-3 py-2.5 rounded-lg {{ $isMine ? 'bg-black/15 text-white' : 'bg-light-surface-container-low dark:bg-dark-surface-container-high text-light-on-surface' }}">
                <span class="material-symbols-outlined text-[20px] shrink-0">schedule</span>
                <div class="min-w-0 flex-1">
                  <p class="text-body-sm font-semibold truncate">{{ $msg->attachment_name ?? 'Lampiran' }}</p>
                  <p class="text-label-sm opacity-80">File kedaluwarsa — file hanya tersimpan 7 hari</p>
                </div>
              </div>
            @elseif($msg->attachment_path)
              @php
                $attUrl = url('/media/' . $msg->attachment_path);
                $attType = (string) $msg->attachment_type;
                $isImage = str_starts_with($attType, 'image/');
                $isVideo = str_starts_with($attType, 'video/');
                $isAudio = str_starts_with($attType, 'audio/');
              @endphp
              <div class="mb-2">
                @if($isImage)
                  <img src="{{ $attUrl }}" alt="{{ $msg->attachment_name }}"
                       onclick="window.openMediaViewer('image', '{{ $attUrl }}', '{{ addslashes($msg->attachment_name ?? 'Foto') }}')"
                       class="max-h-64 w-full rounded-lg object-cover cursor-pointer hover:opacity-95 transition-opacity">
                @elseif($isVideo)
                  <video controls playsinline preload="metadata" class="max-h-64 w-full rounded-lg bg-black">
                    <source src="{{ $attUrl }}" type="{{ $attType }}">
                  </video>
                @elseif($isAudio)
                  <audio controls preload="metadata" class="w-full max-w-xs">
                    <source src="{{ $attUrl }}" type="{{ $attType }}">
                  </audio>
                @else
                  <a href="{{ $attUrl }}" download="{{ $msg->attachment_name }}"
                     class="flex items-center gap-3 px-3 py-2.5 rounded-lg {{ $isMine ? 'bg-black/15 text-white hover:bg-black/25' : 'bg-light-surface-container-low dark:bg-dark-surface-container-high text-light-on-surface hover:bg-light-surface-container' }} transition-colors">
                    <span class="w-9 h-9 rounded-lg {{ $isMine ? 'bg-white/20 text-white' : 'bg-light-primary/10 text-light-primary' }} flex items-center justify-center shrink-0">
                      <span class="material-symbols-outlined text-[20px]">description</span>
                    </span>
                    <div class="min-w-0 flex-1">
                      <p class="text-body-sm font-semibold truncate">{{ $msg->attachment_name ?? 'Dokumen' }}</p>
                      <p class="text-label-sm opacity-80">Ketuk untuk mengunduh</p>
                    </div>
                    <span class="material-symbols-outlined text-[20px] shrink-0">download</span>
                  </a>
                @endif
              </div>
            @endif

            @if($albumFirst->body ?? $msg->body)
              <p class="text-body-md text-pretty whitespace-pre-line break-words [overflow-wrap:anywhere]">{!! \App\Services\MessageMentions::renderHtml($albumFirst, $user->id) !!}</p>
            @endif

            <div class="flex items-center justify-end gap-1.5 mt-1">
              <button type="button" onclick="setReply({{ $msg->id }}, '{{ addslashes($isMine ? 'Anda' : $msg->sender->name) }}', '{{ addslashes(Str::limit($msg->body ?? ($msg->attachment_name ?? 'Lampiran'), 60)) }}')"
                      title="Balas pesan" class="opacity-0 group-hover:opacity-100 transition-opacity cursor-pointer">
                <span class="material-symbols-outlined text-[15px]">reply</span>
              </button>
              <button type="button" onclick="toggleStar({{ $msg->id }}, this)" title="Bintangi pesan"
                      class="{{ $isStarred ? 'opacity-100 text-warning' : 'opacity-0 group-hover:opacity-100' }} transition-opacity cursor-pointer">
                <span class="material-symbols-outlined text-[15px]">star</span>
              </button>
              <span class="text-body-sm {{ $isMine ? 'text-light-on-primary-container' : 'text-light-on-surface-variant' }} tabular-nums">{{ $msg->created_at->format('H.i') }}</span>
              @if($isMine)
                @php
                  $isRead = $msg->read_at && $settings->read_receipts;
                  $isDelivered = ($msg->delivered_at ?? null) || $msg->read_at;
                  $tickState = $isRead ? 'read' : ($isDelivered ? 'delivered' : 'sent');
                @endphp
                <span data-msg-status data-receipt-state="{{ $tickState }}" class="material-symbols-outlined text-[16px] {{ $isRead ? 'text-[#7DD3FC]' : 'text-light-on-primary-container/75' }}" title="{{ $isRead ? 'Dibaca' : ($isDelivered ? 'Sampai ke perangkat' : 'Terkirim') }}">{{ $tickState === 'sent' ? 'done' : 'done_all' }}</span>
              @endif
            </div>
          </div>
        @endforeach
      </div>

      <!-- Scroll to Bottom Button (WhatsApp style) -->
      <button id="scroll-to-bottom-btn" type="button" hidden onclick="window.scrollFeedToBottom(true)" aria-label="Ke pesan terbaru"
              class="absolute bottom-24 lg:bottom-20 right-4 lg:right-8 z-30 h-10 px-3 rounded-full bg-light-surface-container-lowest dark:bg-dark-surface-container border border-light-outline-variant shadow-md flex items-center justify-center gap-1 text-light-on-surface-variant hover:text-light-primary hover:bg-light-surface-container transition-all cursor-pointer">
        <span id="new-msg-pill" hidden class="text-label-sm text-light-primary font-semibold">Pesan baru</span>
        <span class="material-symbols-outlined text-[22px]">keyboard_arrow_down</span>
      </button>

      <!-- Reply Preview Bar -->
      <div id="reply-preview" hidden class="px-gutter-xl py-gutter-sm bg-light-surface-container-lowest dark:bg-dark-surface-container border-t border-light-outline-variant/60 flex items-center justify-between gap-gutter-md">
        <div class="border-l-4 border-light-primary pl-gutter-md min-w-0">
          <p id="reply-sender" class="text-label-md text-light-primary"></p>
          <p id="reply-text" class="text-body-sm text-light-on-surface-variant truncate"></p>
        </div>
        <button type="button" onclick="clearReply()" class="w-7 h-7 rounded-full hover:bg-light-surface-container flex items-center justify-center cursor-pointer">
          <span class="material-symbols-outlined text-[18px]">close</span>
        </button>
      </div>

      <!-- Bottom Composer Bar -->
      @if($isBlocked)
        <footer class="px-gutter-xl py-gutter-md bg-light-surface-container-lowest border-t border-light-outline-variant/60 text-center text-body-sm text-light-error">
          Anda memblokir atau diblokir oleh kontak ini. Buka blokir di Info Kontak untuk mengirim pesan.
        </footer>
      @elseif($activeConversation->isGroup() && !$activeConversation->members_can_send && $activeParticipant?->role !== 'admin')
        <footer class="px-gutter-xl py-gutter-md bg-light-surface-container-lowest border-t border-light-outline-variant/60 text-center text-body-sm text-light-on-surface-variant">
          Hanya Admin Grup yang dapat mengirim pesan di grup ini.
        </footer>
      @else
        <form id="message-form" method="POST" action="{{ route('chat.messages.store', $activeConversation) }}" enctype="multipart/form-data"
              style="z-index:45;pointer-events:auto" class="px-gutter-sm lg:px-gutter-xl pt-gutter-sm pb-[max(0.75rem,env(safe-area-inset-bottom))] lg:py-gutter-md bg-light-surface-container-low dark:bg-dark-surface flex flex-col gap-gutter-sm relative shrink-0">
          @csrf
          <input type="hidden" name="reply_to_id" id="reply-to-id" value="">
          <p id="send-error" hidden role="alert" class="text-body-sm text-light-error dark:text-dark-error px-gutter-sm"></p>

          <!-- Attachment preview (WhatsApp-style): the picked media is
               shown large above the composer before sending, with the
               caption typed in the textarea below it. -->
          <div id="attachment-preview" hidden class="w-full max-w-xl mx-auto bg-light-surface-container-lowest dark:bg-dark-surface-container border border-light-outline-variant/60 dark:border-dark-outline-variant/60 rounded-2xl shadow-sm overflow-hidden">
            <div class="flex items-center gap-gutter-sm px-gutter-md py-gutter-sm">
              <span class="material-symbols-outlined text-[20px] text-light-primary shrink-0">attach_file</span>
              <div class="flex-1 min-w-0">
                <p id="attachment-preview-name" class="text-body-sm font-semibold truncate text-light-on-surface dark:text-dark-on-surface"></p>
                <p id="attachment-preview-size" class="text-label-sm text-light-on-surface-variant"></p>
              </div>
              <button type="button" onclick="addMoreAttachments()" class="px-gutter-md py-1.5 rounded-full bg-light-primary/10 text-light-primary text-label-md cursor-pointer hover:bg-light-primary/20 shrink-0">+ Tambah</button>
              <button type="button" onclick="replaceAttachment()" class="px-gutter-md py-1.5 rounded-full bg-light-surface-container text-light-on-surface text-label-md cursor-pointer hover:bg-light-surface-variant shrink-0">Ganti</button>
              <button type="button" onclick="clearAttachmentPreview()" aria-label="Hapus lampiran" class="w-8 h-8 rounded-full hover:bg-light-surface-container flex items-center justify-center cursor-pointer shrink-0">
                <span class="material-symbols-outlined text-[19px]">close</span>
              </button>
            </div>
            <div id="attachment-preview-grid" hidden class="grid grid-cols-3 sm:grid-cols-4 gap-2 px-gutter-md pb-gutter-md max-h-[42vh] overflow-y-auto"></div>
            <img id="attachment-preview-img" hidden alt="Preview gambar" class="w-full max-h-[38vh] object-contain bg-black/90">
            <video id="attachment-preview-video" hidden controls playsinline preload="metadata" class="w-full max-h-[38vh] bg-black"></video>
            <div id="attachment-preview-audio" hidden class="px-gutter-md pb-gutter-md">
              <audio id="attachment-preview-audio-el" controls preload="metadata" class="w-full"></audio>
            </div>
            <div id="attachment-preview-file" hidden class="px-gutter-md pb-gutter-md">
              <div class="flex items-center gap-gutter-md rounded-xl bg-light-surface-container-low dark:bg-dark-surface-container-high px-gutter-md py-gutter-md">
                <span class="w-11 h-11 rounded-lg bg-light-primary/10 text-light-primary flex items-center justify-center shrink-0">
                  <span class="material-symbols-outlined text-[24px]">description</span>
                </span>
                <p class="text-body-sm text-light-on-surface-variant">File siap dikirim. Tulis keterangan di bawah, lalu ketuk tombol kirim.</p>
              </div>
            </div>
          </div>

          <div class="flex items-center gap-gutter-sm w-full">

          <div id="mention-popover" hidden class="absolute bottom-24 lg:bottom-20 left-4 right-4 lg:right-auto lg:w-72 max-h-56 overflow-y-auto bg-light-surface-container-lowest dark:bg-dark-surface-container border border-light-outline-variant rounded-xl shadow-lg p-1.5 z-30"></div>

          <div id="emoji-popover" hidden class="absolute bottom-24 lg:bottom-20 left-4 bg-light-surface-container-lowest dark:bg-dark-surface-container border border-light-outline-variant rounded-xl shadow-lg p-2 grid grid-cols-6 gap-1 z-30">
            @foreach(['👍','👏','🎉','😊','😂','❤️','🔥','✅','🚀','📌','💡','🙏'] as $em)
              <button type="button" onpointerdown="event.preventDefault()" onclick="insertEmoji('{{ $em }}')" class="w-9 h-9 rounded-lg hover:bg-light-surface-container text-lg cursor-pointer">{{ $em }}</button>
            @endforeach
          </div>

          <div id="composer-pill" class="flex-1 min-h-[48px] bg-light-surface-container-lowest dark:bg-dark-surface-container rounded-full border border-light-outline-variant/60 dark:border-dark-outline-variant/60 px-gutter-md py-1.5 flex items-center gap-gutter-sm shadow-sm min-w-0 cursor-text" style="touch-action:manipulation;-webkit-tap-highlight-color:transparent">
            <button type="button" onpointerdown="event.preventDefault()" onclick="document.getElementById('emoji-popover').toggleAttribute('hidden')" aria-label="Emoji"
                    class="w-8 h-8 rounded-full text-light-on-surface-variant hover:text-light-on-surface flex items-center justify-center cursor-pointer shrink-0">
              <span class="material-symbols-outlined text-[21px]">sentiment_satisfied</span>
            </button>

            <div class="flex-1 flex flex-col min-w-0">
              <textarea id="message-input" name="body" rows="1" autocomplete="off" placeholder="Ketik pesan"
                        class="w-full min-h-[24px] bg-transparent border-none text-[16px] lg:text-body-md text-light-on-surface dark:text-dark-on-surface placeholder:text-light-on-surface-variant focus:ring-0 p-0 outline-none resize-none max-h-28 overflow-y-auto leading-6" style="touch-action:manipulation"></textarea>
            </div>

            <label aria-label="Lampirkan file" title="Lampirkan file" class="w-8 h-8 rounded-full text-light-on-surface-variant hover:text-light-on-surface flex items-center justify-center cursor-pointer shrink-0">
              <span class="material-symbols-outlined text-[21px]">attach_file</span>
              <input id="attachment-input" type="file" name="attachments[]" multiple class="hidden" onchange="updateAttachmentBadge(this)">
            </label>
          </div>

          <button type="submit" aria-label="Kirim pesan"
                  class="inline-flex items-center justify-center w-11 h-11 rounded-full bg-light-primary-container text-light-on-primary hover:bg-light-primary transition-colors cursor-pointer shadow-sm shrink-0">
            <span class="material-symbols-outlined text-[21px]">send</span>
          </button>
          </div>
        </form>
      @endif
    @else
      <div class="flex-1 flex flex-col items-center justify-center text-center p-gutter-xl gap-gutter-md">
        <img src="{{ asset('images/icon.png') }}" alt="FlowEra" class="w-20 h-20 object-contain opacity-80">
        <h2 class="font-headline text-headline-md text-light-on-surface dark:text-dark-on-surface">Selamat Datang di FlowEra</h2>
        <p class="text-body-md text-light-on-surface-variant max-w-md">Pilih obrolan di sebelah kiri atau mulai chat baru dengan rekan tim Anda.</p>
      </div>
    @endif
  </main>
</div>

<!-- Modal: Chat Baru -->
<div id="new-chat-modal" hidden class="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-gutter-lg">
  <div class="w-full max-w-md bg-light-surface-container-lowest dark:bg-dark-surface-container rounded-xl border border-light-outline-variant shadow-xl p-gutter-xl flex flex-col gap-gutter-md max-h-[80vh]">
    <div class="flex items-center justify-between">
      <h2 class="font-headline text-headline-sm text-light-on-surface dark:text-dark-on-surface">Mulai Chat Baru</h2>
      <button type="button" onclick="document.getElementById('new-chat-modal').setAttribute('hidden','')" class="w-8 h-8 rounded-full hover:bg-light-surface-container flex items-center justify-center cursor-pointer">
        <span class="material-symbols-outlined text-[20px]">close</span>
      </button>
    </div>
    <div class="divide-y divide-light-outline-variant/40 overflow-y-auto">
      @foreach($availableContacts as $contact)
        <form method="POST" action="{{ route('chat.start-private') }}">
          @csrf
          <input type="hidden" name="user_id" value="{{ $contact->id }}">
          <button type="submit" class="w-full py-gutter-md flex items-center justify-between hover:bg-light-surface-container-low rounded-lg px-2 text-left cursor-pointer">
            <div class="flex items-center gap-gutter-md">
@include('partials.avatar', ['url' => $contact->avatar_url, 'user_id' => $contact->id, 'state' => $contact->avatar_state, 'initials' => $contact->initials, 'alt' => $contact->name, 'class' => 'w-10 h-10 text-label-lg'])
              <div>
                <p class="text-body-md font-semibold text-light-on-surface dark:text-dark-on-surface">{{ $contact->name }}</p>
                <p class="text-body-sm text-light-on-surface-variant">{{ $contact->division }} • {{ $contact->is_online ? 'Online' : 'Offline' }}</p>
              </div>
            </div>
            <span class="material-symbols-outlined text-[20px] text-light-primary">chat</span>
          </button>
        </form>
      @endforeach
    </div>
  </div>
</div>

<!-- Modal: Info Anggota Grup (klik avatar) -->
<div id="user-info-modal" hidden class="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-gutter-lg">
  <div class="w-full max-w-sm bg-light-surface-container-lowest dark:bg-dark-surface-container rounded-xl border border-light-outline-variant shadow-xl p-gutter-xl flex flex-col items-center gap-gutter-md text-center">
    <div id="user-info-avatar" class="w-24 h-24"></div>
    <div>
      <h2 id="user-info-name" class="font-headline text-headline-sm text-light-on-surface dark:text-dark-on-surface"></h2>
      <p id="user-info-role" class="text-body-md text-light-on-surface-variant"></p>
      <p id="user-info-status" class="text-body-sm"></p>
    </div>
    <div class="flex items-center gap-gutter-sm w-full">
      <button type="button" onclick="document.getElementById('user-info-modal').setAttribute('hidden','')"
              class="flex-1 px-gutter-lg py-gutter-sm rounded-full bg-light-surface-container text-light-on-surface text-label-lg cursor-pointer hover:bg-light-surface-variant">Tutup</button>
      <button type="button" id="user-info-chat-btn"
              class="flex-1 px-gutter-lg py-gutter-sm rounded-full bg-light-primary text-light-on-primary text-label-lg cursor-pointer hover:opacity-90">
        <span class="material-symbols-outlined text-[18px] align-middle">chat</span> Chat
      </button>
    </div>
  </div>
</div>

<!-- Modal: Pesan Berbintang -->
<div id="starred-modal" hidden class="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-gutter-lg">
  <div class="w-full max-w-lg bg-light-surface-container-lowest dark:bg-dark-surface-container rounded-xl border border-light-outline-variant shadow-xl p-gutter-xl flex flex-col gap-gutter-md max-h-[80vh]">
    <div class="flex items-center justify-between">
      <h2 class="font-headline text-headline-sm text-light-on-surface dark:text-dark-on-surface">Pesan Berbintang</h2>
      <button type="button" onclick="document.getElementById('starred-modal').setAttribute('hidden','')" class="w-8 h-8 rounded-full hover:bg-light-surface-container flex items-center justify-center cursor-pointer">
        <span class="material-symbols-outlined text-[20px]">close</span>
      </button>
    </div>
    <div class="divide-y divide-light-outline-variant/40 overflow-y-auto">
      @forelse($starredMessages as $sm)
        <a href="{{ route('chat.show', $sm->conversation_id) }}" class="block py-gutter-md hover:bg-light-surface-container-low rounded-lg px-2">
          <div class="flex items-center justify-between text-label-md text-light-primary">
            <span>{{ $sm->sender->name }} • {{ $sm->conversation->displayNameFor($user->id) }}</span>
            <span class="text-body-sm text-light-on-surface-variant">{{ $sm->created_at->format('d M H.i') }}</span>
          </div>
          <p class="text-body-md text-light-on-surface dark:text-dark-on-surface mt-1">{{ $sm->body ?? $sm->attachment_name }}</p>
        </a>
      @empty
        <p class="py-gutter-lg text-center text-body-md text-light-on-surface-variant">Belum ada pesan berbintang.</p>
      @endforelse
    </div>
  </div>
</div>

<!-- Modal: Media Viewer (Foto Fullscreen) -->
<div id="media-viewer-modal" hidden onclick="if(event.target===this) this.setAttribute('hidden','')" class="fixed inset-0 z-50 bg-black/90 flex flex-col items-center justify-center p-gutter-lg">
  <div class="w-full max-w-4xl flex items-center justify-between text-white mb-3">
    <span id="media-viewer-title" class="text-body-md font-semibold truncate"></span>
    <div class="flex items-center gap-2">
      <a id="media-viewer-download" href="#" download class="w-9 h-9 rounded-full bg-white/15 hover:bg-white/25 flex items-center justify-center">
        <span class="material-symbols-outlined text-[20px]">download</span>
      </a>
      <button type="button" onclick="document.getElementById('media-viewer-modal').setAttribute('hidden','')" class="w-9 h-9 rounded-full bg-white/15 hover:bg-white/25 flex items-center justify-center cursor-pointer">
        <span class="material-symbols-outlined text-[20px]">close</span>
      </button>
    </div>
  </div>
  <div class="relative w-full max-w-4xl flex items-center justify-center">
    <button type="button" id="media-viewer-prev" hidden onclick="window.mediaViewerNav(-1)" aria-label="Sebelumnya" class="absolute left-0 z-10 w-10 h-10 rounded-full bg-white/15 hover:bg-white/25 text-white flex items-center justify-center cursor-pointer"><span class="material-symbols-outlined">chevron_left</span></button>
    <img id="media-viewer-img" src="" alt="" class="max-h-[82vh] max-w-full rounded-lg object-contain">
    <video id="media-viewer-video" hidden controls playsinline class="max-h-[82vh] max-w-full rounded-lg bg-black"></video>
    <button type="button" id="media-viewer-next" hidden onclick="window.mediaViewerNav(1)" aria-label="Berikutnya" class="absolute right-0 z-10 w-10 h-10 rounded-full bg-white/15 hover:bg-white/25 text-white flex items-center justify-center cursor-pointer"><span class="material-symbols-outlined">chevron_right</span></button>
  </div>
  <p id="media-viewer-counter" hidden class="text-white/80 text-label-md mt-2"></p>
</div>

<!-- Modal: Simulasi Panggilan -->
<div id="call-modal" hidden class="fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-gutter-lg">
  <div class="w-full max-w-sm bg-light-surface-container-lowest dark:bg-dark-surface-container rounded-xl border border-light-outline-variant shadow-xl p-gutter-xl flex flex-col items-center text-center gap-gutter-md">
    <div class="w-16 h-16 rounded-full bg-light-primary-container text-light-on-primary flex items-center justify-center animate-pulse">
      <span class="material-symbols-outlined text-[32px]">call</span>
    </div>
    <h3 id="call-title" class="font-headline text-headline-sm text-light-on-surface dark:text-dark-on-surface"></h3>
    <p id="call-target" class="text-body-md text-light-on-surface-variant"></p>
    <p class="text-body-sm text-success">Menghubungkan melalui FlowEra RTC...</p>
    <button type="button" onclick="document.getElementById('call-modal').setAttribute('hidden','')" class="px-gutter-xl py-gutter-sm rounded-full bg-light-error text-light-on-error text-label-lg cursor-pointer">Akhiri Panggilan</button>
  </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
  const chatRoomMain = document.getElementById('chat-room-main');
  function syncMobileViewport() {
    if (!chatRoomMain || window.innerWidth >= 1024) {
      if (chatRoomMain) chatRoomMain.style.height = '';
      return;
    }
    const vv = window.visualViewport;
    const vh = vv ? vv.height : window.innerHeight;
    chatRoomMain.style.height = vh + 'px';
    chatRoomMain.style.top = (vv ? vv.offsetTop : 0) + 'px';
    // Never force-scroll here: visualViewport fires while the mobile
    // keyboard opens/closes, and scrollTo(0,0) mid-typing made the
    // page jump and could drop focus (keyboard closing by itself).
  }
  window.visualViewport?.addEventListener('resize', syncMobileViewport);
  window.visualViewport?.addEventListener('scroll', syncMobileViewport);
  document.getElementById('message-input')?.addEventListener('blur', () => {
    setTimeout(syncMobileViewport, 120);
  });
  syncMobileViewport();

  document.getElementById('composer-pill')?.addEventListener('pointerdown', (e) => {
    if (e.target.closest('button, label, input, a')) return;
    const input = document.getElementById('message-input');
    if (input && document.activeElement !== input) {
      e.preventDefault();
      input.focus({ preventScroll: true });
    }
  });

  const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
  const feed = document.getElementById('messages-feed');
  const scrollToBottomBtn = document.getElementById('scroll-to-bottom-btn');

  function scrollFeedToBottom(smooth = false) {
    if (!feed) return;
    if (smooth) {
      feed.scrollTo({ top: feed.scrollHeight, behavior: 'smooth' });
    } else {
      feed.scrollTop = feed.scrollHeight;
      requestAnimationFrame(() => { feed.scrollTop = feed.scrollHeight; });
      setTimeout(() => { feed.scrollTop = feed.scrollHeight; }, 60);
    }
  }
  window.scrollFeedToBottom = scrollFeedToBottom;
  scrollFeedToBottom();

  feed?.addEventListener('scroll', () => {
    if (!scrollToBottomBtn) return;
    const distanceFromBottom = feed.scrollHeight - feed.scrollTop - feed.clientHeight;
    if (distanceFromBottom > 120) {
      scrollToBottomBtn.removeAttribute('hidden');
    } else {
      scrollToBottomBtn.setAttribute('hidden', '');
    }
  });

  // Dropdowns & Modals
  const listMenuBtn = document.getElementById('list-menu-btn');
  const listDropdown = document.getElementById('list-dropdown');
  listMenuBtn?.addEventListener('click', () => listDropdown.toggleAttribute('hidden'));

  const roomMenuBtn = document.getElementById('room-menu-btn');
  const roomDropdown = document.getElementById('room-dropdown');
  roomMenuBtn?.addEventListener('click', () => roomDropdown.toggleAttribute('hidden'));

  document.getElementById('new-chat-btn')?.addEventListener('click', () => {
    document.getElementById('new-chat-modal').removeAttribute('hidden');
  });

  // PWA Banner: hidden when already installed as an app or dismissed.
  const pwaBanner = document.getElementById('pwa-banner');
  const hidePwaBanner = (remember) => {
    pwaBanner?.setAttribute('hidden', '');
    if (remember) localStorage.setItem('flowera_pwa_dismissed', '1');
  };
  if (window.isFloweraPwaInstalled?.() || localStorage.getItem('flowera_pwa_dismissed') === '1') {
    hidePwaBanner(false);
  }
  window.addEventListener('flowera:pwa-installed', () => hidePwaBanner(true));
  window.addEventListener('flowera:pwa-installable', () => {
    if (!window.isFloweraPwaInstalled?.()) pwaBanner?.removeAttribute('hidden');
  });
  document.getElementById('close-pwa-btn')?.addEventListener('click', () => hidePwaBanner(true));
  document.getElementById('pwa-trigger-btn')?.addEventListener('click', () => {
    if (window.isFloweraPwaInstalled?.()) return;
    pwaBanner?.removeAttribute('hidden');
    localStorage.removeItem('flowera_pwa_dismissed');
  });
  document.getElementById('pwa-install-action')?.addEventListener('click', async () => {
    const outcome = await window.installFloweraPwa?.();
    // Only remember dismissal when the browser really offered the
    // prompt; if it was unavailable the user may succeed later.
    if (outcome === 'accepted' || outcome === 'installed') hidePwaBanner(true);
    else if (outcome === 'dismissed') hidePwaBanner(true);
  });

  // Inline-media type with extension fallback: a stored
  // attachment_type may be generic (hosting detector did not know
  // WebP), and a picked file's browser type may be empty. Without
  // this, WebP rendered as a download-only document instead of an
  // image in the bubble, album grid, and lightbox.
  function attachmentMimeOf(type, name) {
    let t = String(type || '').toLowerCase().split(';')[0].trim();
    if (t === 'image/x-webp') t = 'image/webp';
    if (t && t !== 'application/octet-stream' && t !== 'binary/octet-stream') return t;
    const ext = String(name || '').split('.').pop().toLowerCase();
    const byExt = {
      jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', gif: 'image/gif',
      webp: 'image/webp', bmp: 'image/bmp', avif: 'image/avif',
      heic: 'image/heic', heif: 'image/heif',
      mp4: 'video/mp4', m4v: 'video/mp4', mov: 'video/quicktime',
      webm: 'video/webm', mkv: 'video/x-matroska', avi: 'video/x-msvideo', '3gp': 'video/3gpp',
      mp3: 'audio/mpeg', wav: 'audio/wav', ogg: 'audio/ogg', opus: 'audio/opus',
      m4a: 'audio/mp4', aac: 'audio/aac', flac: 'audio/flac',
    };
    return byExt[ext] || t || 'application/octet-stream';
  }
  window.__floweraAttachmentMimeOf = attachmentMimeOf;

  // Media viewer with album navigation: swipe, arrows, keyboard.
  window.__floweraViewerAlbum = [];
  window.__floweraViewerIndex = 0;
  function showViewerItem() {
    const items = window.__floweraViewerAlbum;
    const item = items[window.__floweraViewerIndex];
    if (!item) return;
    const img = document.getElementById('media-viewer-img');
    const video = document.getElementById('media-viewer-video');
    const isVideo = String(item.type || '').startsWith('video/');
    img.hidden = isVideo;
    video.hidden = !isVideo;
    if (isVideo) { video.src = item.url; video.play?.().catch(() => {}); }
    else { video.pause?.(); video.removeAttribute('src'); img.src = item.url; }
    document.getElementById('media-viewer-title').textContent = item.name || 'Foto';
    const dl = document.getElementById('media-viewer-download');
    dl.href = item.url;
    dl.setAttribute('download', item.name || 'foto');
    const multi = items.length > 1;
    document.getElementById('media-viewer-prev').hidden = !multi;
    document.getElementById('media-viewer-next').hidden = !multi;
    const counter = document.getElementById('media-viewer-counter');
    counter.hidden = !multi;
    counter.textContent = (window.__floweraViewerIndex + 1) + ' / ' + items.length;
    document.getElementById('media-viewer-modal').removeAttribute('hidden');
  }
  window.mediaViewerNav = function (dir) {
    const items = window.__floweraViewerAlbum;
    if (!items.length) return;
    window.__floweraViewerIndex = (window.__floweraViewerIndex + dir + items.length) % items.length;
    showViewerItem();
  };
  window.openMediaViewer = function (type, url, title, albumItems, albumIndex) {
    const items = (albumItems && albumItems.length)
      ? albumItems.map((a) => ({ ...a, type: attachmentMimeOf(a.type, a.name) }))
          .filter((a) => a.type.startsWith('image/') || a.type.startsWith('video/'))
      : [{ url, name: title, type: type === 'video' ? 'video/mp4' : 'image/jpeg' }];
    if (!items.length) return;
    window.__floweraViewerAlbum = items;
    const startUrl = albumItems && albumItems[albumIndex] ? albumItems[albumIndex].url : url;
    const found = items.findIndex((a) => a.url === startUrl);
    window.__floweraViewerIndex = found >= 0 ? found : 0;
    showViewerItem();
  };
  document.addEventListener('keydown', (e) => {
    const modal = document.getElementById('media-viewer-modal');
    if (!modal || modal.hasAttribute('hidden')) return;
    if (e.key === 'ArrowLeft') window.mediaViewerNav(-1);
    if (e.key === 'ArrowRight') window.mediaViewerNav(1);
    if (e.key === 'Escape') modal.setAttribute('hidden', '');
  });
  let viewerTouchX = null;
  document.getElementById('media-viewer-modal')?.addEventListener('touchstart', (e) => {
    viewerTouchX = e.changedTouches[0].clientX;
  }, { passive: true });
  document.getElementById('media-viewer-modal')?.addEventListener('touchend', (e) => {
    if (viewerTouchX === null) return;
    const dx = e.changedTouches[0].clientX - viewerTouchX;
    viewerTouchX = null;
    if (Math.abs(dx) > 48) window.mediaViewerNav(dx < 0 ? 1 : -1);
  }, { passive: true });
  // Album tile click (server-rendered and JS-built bubbles).
  document.addEventListener('click', (e) => {
    const tile = e.target.closest('[data-album-tile]');
    if (!tile) return;
    const bubble = tile.closest('[data-album-items]');
    let items = [];
    try { items = JSON.parse(bubble?.dataset.albumItems || '[]'); } catch (err) {}
    const index = Number(tile.dataset.albumTile || 0);
    const item = items[index];
    if (item) window.openMediaViewer('image', item.url, item.name, items, index);
  });

  function openCallModal(type, target) {
    document.getElementById('call-title').textContent = type;
    document.getElementById('call-target').textContent = target;
    document.getElementById('call-modal').removeAttribute('hidden');
  }

  function setReply(id, sender, text) {
    document.getElementById('reply-to-id').value = id;
    document.getElementById('reply-sender').textContent = sender;
    document.getElementById('reply-text').textContent = text;
    document.getElementById('reply-preview').removeAttribute('hidden');
    document.getElementById('message-input')?.focus({ preventScroll: true });
  }

  function clearReply() {
    document.getElementById('reply-to-id').value = '';
    document.getElementById('reply-preview').setAttribute('hidden', '');
  }

  // --- Swipe right to reply (WhatsApp-style) + quote jump ---
  // Dragging a bubble right past the threshold arms reply mode for
  // that message; the bubble springs back. Works with touch and
  // mouse. Vertical scrolling is untouched (touch-action: pan-y,
  // and a mostly-vertical move cancels the drag).
  let swipeState = null;
  let suppressNextClick = false;
  function swipeReset(bubble) {
    if (!bubble) return;
    bubble.classList.remove('flowera-swipe-replying');
    bubble.style.transition = 'transform .18s ease';
    bubble.style.transform = '';
    bubble.querySelector('.flowera-reply-arrow')?.remove();
    setTimeout(() => { bubble.style.transition = ''; }, 200);
  }
  feed?.addEventListener('pointerdown', (e) => {
    if (e.button !== undefined && e.button !== 0) return;
    if (e.target.closest('button, a, video, audio, input, textarea, select, [data-reply-quote]')) return;
    const bubble = e.target.closest('[data-message-id]');
    if (!bubble || !/^\d+$/.test(bubble.dataset.messageId || '')) return;
    swipeState = {
      bubble, pointerId: e.pointerId,
      startX: e.clientX, startY: e.clientY,
      dx: 0, dragging: false, armed: false, arrow: null,
    };
  });
  feed?.addEventListener('pointermove', (e) => {
    const st = swipeState;
    if (!st || e.pointerId !== st.pointerId) return;
    const dx = e.clientX - st.startX;
    const dy = e.clientY - st.startY;
    if (!st.dragging) {
      if (Math.abs(dy) > 14 && Math.abs(dy) >= Math.abs(dx)) { swipeState = null; return; }
      if (dx < 10) return;
      st.dragging = true;
      st.bubble.classList.add('flowera-swipe-replying');
      st.bubble.style.transition = 'none';
      const arrow = document.createElement('span');
      arrow.className = 'flowera-reply-arrow';
      arrow.innerHTML = '<span class="material-symbols-outlined">reply</span>';
      st.bubble.appendChild(arrow);
      st.arrow = arrow;
      try { st.bubble.setPointerCapture(e.pointerId); } catch (err) {}
    }
    st.dx = Math.max(0, dx);
    const shift = Math.min(st.dx * 0.55, 72);
    st.bubble.style.transform = `translateX(${shift}px)`;
    if (st.arrow) {
      const p = Math.min(st.dx / 56, 1);
      st.arrow.style.opacity = String(p);
      st.arrow.style.transform = `translateY(-50%) scale(${0.7 + 0.3 * p})`;
    }
    const armed = st.dx >= 56;
    if (armed && !st.armed) {
      st.armed = true;
      try { navigator.vibrate?.(15); } catch (err) {}
    } else if (!armed) {
      st.armed = false;
    }
    if (e.cancelable) e.preventDefault();
  }, { passive: false });
  function swipeEnd(e) {
    const st = swipeState;
    if (!st || (e.pointerId !== undefined && e.pointerId !== st.pointerId)) return;
    swipeState = null;
    if (st.dragging && st.armed) {
      suppressNextClick = true;
      setTimeout(() => { suppressNextClick = false; }, 350);
      setReply(
        Number(st.bubble.dataset.messageId),
        st.bubble.dataset.replySender || '',
        st.bubble.dataset.replyText || 'Lampiran'
      );
    }
    swipeReset(st.bubble);
  }
  feed?.addEventListener('pointerup', swipeEnd);
  feed?.addEventListener('pointercancel', swipeEnd);
  feed?.addEventListener('click', (e) => {
    if (suppressNextClick) { e.preventDefault(); e.stopPropagation(); suppressNextClick = false; return; }
    const replyBtn = e.target.closest('[data-reply-btn]');
    if (replyBtn) {
      const bubble = replyBtn.closest('[data-message-id]');
      setReply(Number(replyBtn.dataset.replyBtn), bubble?.dataset.replySender || '', bubble?.dataset.replyText || 'Lampiran');
      return;
    }
    // A clicked message link opens in a new tab; it must not also
    // jump to the quoted message.
    if (e.target.closest('a.flowera-message-link')) return;
    const quote = e.target.closest('[data-reply-quote]');
    if (quote) window.jumpToMessage(Number(quote.dataset.replyQuote));
  }, true);
  feed?.addEventListener('keydown', (e) => {
    if (e.key !== 'Enter' && e.key !== ' ') return;
    const quote = e.target.closest?.('[data-reply-quote]');
    if (quote && e.target === quote) {
      e.preventDefault();
      window.jumpToMessage(Number(quote.dataset.replyQuote));
    }
  });

  // Clicking a quote jumps to the original message and highlights
  // it briefly. If it is not loaded yet, older pages are fetched
  // (same endpoint as infinite scroll) until it appears.
  window.jumpToMessage = async function (messageId) {
    if (!feed || !messageId) return false;
    let target = feed.querySelector(`[data-message-id="${messageId}"]`);
    let guard = 0;
    while (!target && guard++ < 12) {
      const ids = [...feed.querySelectorAll('[data-message-id]')]
        .map(el => Number(el.dataset.messageId)).filter(Boolean);
      if (!ids.length) break;
      const oldest = Math.min(...ids);
      if (messageId >= oldest) break;
      const res = await fetch(`/chat/${window.__floweraCurrentConvId}/messages?before_id=${oldest}&limit=50`, {
        headers: { 'Accept': 'application/json' },
      }).catch(() => null);
      if (!res || !res.ok) break;
      const data = await res.json().catch(() => null);
      const older = data?.messages || [];
      if (!older.length) break;
      const datePill = feed.firstElementChild;
      older.forEach((m) => {
        if (feed.querySelector(`[data-message-id="${m.id}"]`)) return;
        const el = window.__floweraBuildMessageElement?.(m);
        if (!el) return;
        if (datePill && datePill.nextSibling) feed.insertBefore(el, datePill.nextSibling);
        else feed.appendChild(el);
      });
      target = feed.querySelector(`[data-message-id="${messageId}"]`);
      if (!data.has_more) break;
    }
    if (!target) return false;
    target.scrollIntoView({ behavior: 'smooth', block: 'center' });
    target.classList.add('flowera-jump-highlight');
    setTimeout(() => target.classList.remove('flowera-jump-highlight'), 1800);
    return true;
  };

  function insertEmoji(em) {
    const input = document.getElementById('message-input');
    if (input) {
      input.value += em;
      input.dispatchEvent(new Event('input', { bubbles: true }));
      input.focus();
    }
    document.getElementById('emoji-popover')?.setAttribute('hidden', '');
  }

  // --- Attachment preview (WhatsApp-style) ---
  // Picked media must be visible before sending: image shown,
  // video playable, name + size, Ganti/Hapus buttons, caption in
  // the textarea below. State lives on window so an SPA re-render
  // (which replaces #spa-root and re-runs this script) can restore
  // the preview and re-attach the file instead of losing it.
  // NOTE: these are called from inline onchange/onclick, so they
  // must be on window — plain declarations inside this IIFE are
  // invisible to inline handlers (that is why no badge/preview
  // ever appeared after picking a file).
  function formatFileSize(bytes) {
    if (!bytes && bytes !== 0) return '';
    if (bytes < 1024) return bytes + ' B';
    if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1).replace('.', ',') + ' KB';
    if (bytes < 1024 * 1024 * 1024) return (bytes / (1024 * 1024)).toFixed(1).replace('.', ',') + ' MB';
    return (bytes / (1024 * 1024 * 1024)).toFixed(2).replace('.', ',') + ' GB';
  }
  function attachmentKind(file) {
    const type = file.type || '';
    if (type.startsWith('image/')) return 'image';
    if (type.startsWith('video/')) return 'video';
    if (type.startsWith('audio/')) return 'audio';
    const ext = (file.name.split('.').pop() || '').toLowerCase();
    if (['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'avif', 'heic', 'heif'].includes(ext)) return 'image';
    if (['mp4', 'webm', 'mov', 'm4v', 'mkv', 'avi', '3gp'].includes(ext)) return 'video';
    if (['mp3', 'ogg', 'wav', 'm4a', 'aac', 'opus'].includes(ext)) return 'audio';
    return 'file';
  }
  const MAX_ATTACHMENT_FILES = 100;
  function attachmentItems() {
    return window.__floweraAttachmentPreview?.items || [];
  }
  function syncAttachmentInput() {
    const input = document.getElementById('attachment-input');
    if (!input) return;
    try {
      const dt = new DataTransfer();
      attachmentItems().forEach((item) => dt.items.add(item.file));
      input.files = dt.files;
    } catch (e) {}
  }
  function renderAttachmentPreview() {
    const state = window.__floweraAttachmentPreview;
    const items = state?.items || [];
    const panel = document.getElementById('attachment-preview');
    if (!panel) return;
    const img = document.getElementById('attachment-preview-img');
    const video = document.getElementById('attachment-preview-video');
    const audioWrap = document.getElementById('attachment-preview-audio');
    const audioEl = document.getElementById('attachment-preview-audio-el');
    const fileWrap = document.getElementById('attachment-preview-file');
    const grid = document.getElementById('attachment-preview-grid');
    const input = document.getElementById('message-input');
    [img, video, audioWrap, fileWrap, grid].forEach((el) => el?.setAttribute('hidden', ''));
    const convId = Number(window.__floweraCurrentConvId || 0);
    if (!items.length || (state.convId && convId && state.convId !== convId)) {
      panel.setAttribute('hidden', '');
      if (img) img.removeAttribute('src');
      if (video) { video.pause?.(); video.removeAttribute('src'); video.load?.(); }
      if (audioEl) { audioEl.pause?.(); audioEl.removeAttribute('src'); }
      if (grid) grid.innerHTML = '';
      if (input) input.placeholder = 'Ketik pesan';
      return;
    }
    const totalSize = items.reduce((sum, item) => sum + item.file.size, 0);
    document.getElementById('attachment-preview-name').textContent =
      items.length === 1 ? items[0].file.name : items.length + ' file dipilih';
    document.getElementById('attachment-preview-size').textContent =
      formatFileSize(totalSize) + (items.length > 1 ? ' • maks ' + MAX_ATTACHMENT_FILES + ' file' : (items[0].file.type ? ' • ' + items[0].file.type : ''));
    if (items.length === 1) {
      const item = items[0];
      if (grid) grid.innerHTML = '';
      if (item.kind === 'image' && img) {
        img.src = item.url;
        img.removeAttribute('hidden');
      } else if (item.kind === 'video' && video) {
        if (video.getAttribute('src') !== item.url) video.src = item.url;
        video.removeAttribute('hidden');
      } else if (item.kind === 'audio' && audioWrap && audioEl) {
        if (audioEl.getAttribute('src') !== item.url) audioEl.src = item.url;
        audioWrap.removeAttribute('hidden');
      } else {
        fileWrap?.removeAttribute('hidden');
      }
    } else if (grid) {
      // Multi-media grid: thumbnail per file, remove one by one.
      grid.innerHTML = '';
      items.forEach((item) => {
        const tile = document.createElement('div');
        tile.className = 'relative rounded-xl overflow-hidden bg-light-surface-container-low dark:bg-dark-surface-container-high border border-light-outline-variant/50';
        tile.dataset.attachmentItemId = item.id;
        let media;
        if (item.kind === 'image') {
          media = document.createElement('img');
          media.src = item.url;
          media.alt = item.file.name;
          media.className = 'w-full h-24 object-cover';
        } else if (item.kind === 'video') {
          media = document.createElement('video');
          media.src = item.url;
          media.controls = true;
          media.playsInline = true;
          media.preload = 'metadata';
          media.className = 'w-full h-24 object-cover bg-black';
        } else {
          media = document.createElement('div');
          media.className = 'w-full h-24 flex items-center justify-center text-light-primary';
          media.innerHTML = '<span class="material-symbols-outlined text-[36px]">' +
            (item.kind === 'audio' ? 'audio_file' : 'description') + '</span>';
        }
        const meta = document.createElement('div');
        meta.className = 'px-2 py-1.5';
        const name = document.createElement('p');
        name.className = 'text-label-sm font-semibold truncate text-light-on-surface dark:text-dark-on-surface';
        name.textContent = item.file.name;
        const size = document.createElement('p');
        size.className = 'text-label-sm text-light-on-surface-variant';
        size.textContent = formatFileSize(item.file.size);
        const status = document.createElement('p');
        status.className = 'text-label-sm text-light-primary';
        status.dataset.attachmentItemStatus = item.id;
        meta.append(name, size, status);
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.setAttribute('aria-label', 'Hapus ' + item.file.name);
        remove.className = 'absolute top-1 right-1 w-7 h-7 rounded-full bg-black/60 text-white flex items-center justify-center cursor-pointer';
        remove.innerHTML = '<span class="material-symbols-outlined text-[16px]">close</span>';
        remove.onclick = () => window.removeAttachmentItem(item.id);
        tile.append(media, meta, remove);
        grid.appendChild(tile);
      });
      grid.removeAttribute('hidden');
    }
    panel.removeAttribute('hidden');
    if (input) input.placeholder = 'Tambah keterangan...';
  }
  function setAttachmentItems(items) {
    if (!items.length) {
      window.__floweraAttachmentPreview = null;
    } else {
      window.__floweraAttachmentPreview = {
        items,
        // Back-compat single-file fields (layout guard, temp bubble).
        file: items[0].file,
        kind: items[0].kind,
        url: items[0].url,
        convId: Number(window.__floweraCurrentConvId || 0),
      };
    }
    syncAttachmentInput();
    renderAttachmentPreview();
  }
  function addAttachmentFiles(fileList, replace = false) {
    const picked = Array.from(fileList || []);
    if (!picked.length) return;
    const existing = replace ? [] : attachmentItems();
    if (replace) existing.forEach((prev) => URL.revokeObjectURL(prev.url));
    const room = Math.max(0, MAX_ATTACHMENT_FILES - existing.length);
    const accepted = picked.slice(0, room);
    const items = existing.concat(accepted.map((file) => ({
      id: 'att-' + Date.now() + '-' + Math.random().toString(36).slice(2),
      file,
      kind: attachmentKind(file),
      // Local object URL: preview works instantly, also for large
      // files that will go through chunked upload.
      url: URL.createObjectURL(file),
    })));
    setAttachmentItems(items);
    if (picked.length > room) {
      const sizeEl = document.getElementById('attachment-preview-size');
      if (sizeEl) sizeEl.textContent += ' • hanya ' + MAX_ATTACHMENT_FILES + ' file pertama yang diambil';
    }
  }
  window.updateAttachmentBadge = function (input) {
    const replace = !!window.__floweraAttachmentReplace;
    window.__floweraAttachmentReplace = false;
    addAttachmentFiles(input.files, replace);
    document.getElementById('message-input')?.focus({ preventScroll: true });
  };
  window.addMoreAttachments = function () {
    window.__floweraAttachmentReplace = false;
    document.getElementById('attachment-input')?.click();
  };
  window.replaceAttachment = function () {
    window.__floweraAttachmentReplace = true;
    document.getElementById('attachment-input')?.click();
  };
  window.removeAttachmentItem = function (itemId) {
    const items = attachmentItems();
    const removed = items.find((item) => item.id === itemId);
    if (removed) URL.revokeObjectURL(removed.url);
    setAttachmentItems(items.filter((item) => item.id !== itemId));
  };
  window.clearAttachmentPreview = function () {
    attachmentItems().forEach((prev) => URL.revokeObjectURL(prev.url));
    const input = document.getElementById('attachment-input');
    if (input) input.value = '';
    setAttachmentItems([]);
    document.getElementById('message-input')?.focus({ preventScroll: true });
  };
  // Restore after SPA re-render / returning to this conversation:
  // re-attach the kept files to the fresh input and show preview.
  window.restoreAttachmentPreview = function () {
    const state = window.__floweraAttachmentPreview;
    const convId = Number(window.__floweraCurrentConvId || 0);
    if (!state?.items?.length || (state.convId && convId && state.convId !== convId)) {
      renderAttachmentPreview();
      return;
    }
    syncAttachmentInput();
    renderAttachmentPreview();
  };
  window.__floweraFormatFileSize = formatFileSize;
  window.__floweraAttachmentItems = attachmentItems;
  // Confirmed send of one file: drop it + revoke its object URL,
  // keep the rest (failed files stay for retry).
  window.__floweraRemoveSentAttachment = function (itemId) {
    const items = attachmentItems();
    const sent = items.find((item) => item.id === itemId);
    if (sent) URL.revokeObjectURL(sent.url);
    setAttachmentItems(items.filter((item) => item.id !== itemId));
  };
  window.__floweraClearAttachmentState = function () {
    attachmentItems().forEach((prev) => URL.revokeObjectURL(prev.url));
    setAttachmentItems([]);
  };
  // Same inline-handler visibility fix for the other composer
  // helpers referenced from markup.
  window.clearReply = clearReply;
  window.insertEmoji = insertEmoji;
  window.setReply = setReply;

  async function toggleStar(messageId, btn) {
    const res = await fetch(`/messages/${messageId}/star`, {
      method: 'POST',
      headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
    });
    if (res.ok) {
      const data = await res.json();
      btn.classList.toggle('text-warning', data.starred);
      btn.classList.toggle('opacity-100', data.starred);
    }
  }

  // Live Chat List Search (instant filter without reload)
  document.getElementById('chat-list-search')?.addEventListener('input', (e) => {
    const q = e.target.value.trim().toLowerCase();
    document.querySelectorAll('.chat-list-item').forEach((item) => {
      const text = item.textContent.toLowerCase();
      item.style.display = (!q || text.includes(q)) ? 'flex' : 'none';
    });
  });

  // Keyboard shortcuts
  document.addEventListener('keydown', (e) => {
    if (e.ctrlKey && e.key.toLowerCase() === 'f') {
      e.preventDefault();
      document.getElementById('chat-list-search')?.focus();
    }
  });

  // Real-time In-Chat Search (Highlight + Up/Down Navigation)
  let searchMatches = [];
  let searchIndex = -1;
  const inChatSearchInput = document.getElementById('in-chat-search-input');
  const inChatSearchCount = document.getElementById('in-chat-search-count');

  function clearSearchHighlights() {
    if (!feed) return;
    feed.querySelectorAll('[data-message-id] p.whitespace-pre-line').forEach((p) => {
      if (p.dataset.origText !== undefined) {
        p.textContent = p.dataset.origText;
      }
    });
    searchMatches = [];
    searchIndex = -1;
    if (inChatSearchCount) inChatSearchCount.textContent = '0/0';
  }

  function runChatSearch() {
    clearSearchHighlights();
    const q = (inChatSearchInput?.value || '').trim();
    if (!q || !feed) return;

    const escaped = q.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    const regex = new RegExp(`(${escaped})`, 'gi');

    feed.querySelectorAll('[data-message-id] p.whitespace-pre-line').forEach((p) => {
      if (p.dataset.origText === undefined) {
        p.dataset.origText = p.textContent;
      }
      const orig = p.dataset.origText;
      if (!regex.test(orig)) return;
      regex.lastIndex = 0;

      const parts = orig.split(regex);
      p.innerHTML = parts.map((part, idx) =>
        idx % 2 === 1
          ? `<mark class="chat-search-mark bg-warning-container text-on-warning-container rounded px-0.5">${part.replace(/[&<>"']/g, s => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[s]))}</mark>`
          : part.replace(/[&<>"']/g, s => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[s]))
      ).join('');
    });

    searchMatches = Array.from(feed.querySelectorAll('mark.chat-search-mark'));
    if (searchMatches.length > 0) {
      searchIndex = searchMatches.length - 1;
      focusSearchMatch();
    }
  }

  function focusSearchMatch() {
    searchMatches.forEach((m, i) => {
      m.classList.toggle('ring-2', i === searchIndex);
      m.classList.toggle('ring-light-primary', i === searchIndex);
    });
    if (inChatSearchCount) {
      inChatSearchCount.textContent = `${searchIndex + 1}/${searchMatches.length}`;
    }
    searchMatches[searchIndex]?.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }

  window.jumpChatSearch = function (dir) {
    if (searchMatches.length === 0) return;
    searchIndex = (searchIndex + dir + searchMatches.length) % searchMatches.length;
    focusSearchMatch();
  };

  window.closeChatSearch = function () {
    if (inChatSearchInput) inChatSearchInput.value = '';
    clearSearchHighlights();
    document.getElementById('in-chat-search')?.setAttribute('hidden', '');
  };

  inChatSearchInput?.addEventListener('input', runChatSearch);
  inChatSearchInput?.addEventListener('keydown', (e) => {
    if (e.key === 'Enter') {
      e.preventDefault();
      window.jumpChatSearch(e.shiftKey ? -1 : -1);
    }
  });

  // --- Unread badge + bold styling for chat list items ---
  // A conversation only counts as "being read" when its room is
  // actually visible: on mobile the list route keeps the room pane
  // hidden, and a background tab is not being looked at either.
  window.floweraRoomVisible = function () {
    if (document.visibilityState !== 'visible') return false;
    const main = document.getElementById('chat-room-main');
    if (!main || main.classList.contains('hidden')) return false;
    return window.getComputedStyle(main).display !== 'none';
  };
  window.floweraSetChatItemUnread = function (item, count) {
    if (!item) return;
    count = Math.max(0, Number(count) || 0);
    item.dataset.unreadCount = count;
    item.dataset.unreadUpdatedAt = Date.now();
    const nameEl = item.querySelector('[data-chat-name]');
    if (nameEl) nameEl.classList.toggle('font-bold', count > 0);
    const prevWrap = item.querySelector('[data-last-preview-wrap]');
    if (prevWrap) {
      prevWrap.classList.toggle('font-semibold', count > 0);
      prevWrap.classList.toggle('text-light-on-surface', count > 0);
      prevWrap.classList.toggle('dark:text-dark-on-surface', count > 0);
      prevWrap.classList.toggle('text-light-on-surface-variant', count === 0);
      prevWrap.classList.toggle('dark:text-dark-on-surface-variant', count === 0);
    }
    const timeEl = item.querySelector('[data-last-time]');
    if (timeEl) {
      timeEl.classList.toggle('text-light-primary', count > 0);
      timeEl.classList.toggle('font-semibold', count > 0);
      timeEl.classList.toggle('text-light-on-surface-variant', count === 0);
    }
    let badge = item.querySelector('[data-unread-badge]');
    if (count > 0) {
      if (!badge) {
        const wrap = item.querySelector('[data-unread-wrap]');
        if (wrap) {
          badge = document.createElement('span');
          badge.setAttribute('data-unread-badge', '');
          badge.className = 'min-w-[20px] h-5 px-1.5 rounded-full bg-light-primary-container text-light-on-primary text-label-md flex items-center justify-center tabular-nums';
          wrap.appendChild(badge);
        }
      }
      if (badge) badge.textContent = count > 99 ? '99+' : count;
    } else if (badge) {
      badge.remove();
      window.floweraSetChatItemMention?.(item, 0);
    }
  };
  // "@" badge: this user was tagged in unread group messages.
  window.floweraSetChatItemMention = function (item, count) {
    if (!item) return;
    count = Math.max(0, Number(count) || 0);
    item.dataset.mentionUnreadCount = count;
    let badge = item.querySelector('[data-mention-badge]');
    if (count > 0) {
      if (!badge) {
        const wrap = item.querySelector('[data-unread-wrap]');
        if (!wrap) return;
        badge = document.createElement('span');
        badge.setAttribute('data-mention-badge', '');
        badge.className = 'min-w-[20px] h-5 px-1.5 rounded-full bg-light-error-container text-light-on-error-container text-label-md font-bold flex items-center justify-center';
        wrap.prepend(badge);
      }
      badge.title = `Anda disebut dalam ${count} pesan`;
      badge.textContent = '@' + (count > 1 ? count : '');
    } else if (badge) {
      badge.remove();
    }
  };

  // --- Receipt ticks (sent / delivered / read) + typing ---
  const floweraReceiptRank = { sent: 0, delivered: 1, read: 2 };
  window.floweraSetListTick = function (item, state, senderIsMine) {
    if (!item) return;
    let tick = item.querySelector('[data-list-tick]');
    if (!tick) {
      const wrap = item.querySelector('[data-last-preview-wrap]');
      if (!wrap) return;
      tick = document.createElement('span');
      tick.setAttribute('data-list-tick', '');
      tick.className = 'material-symbols-outlined text-[16px] shrink-0';
      wrap.prepend(tick);
    }
    if (!senderIsMine) { tick.setAttribute('hidden', ''); return; }
    const current = tick.dataset.receiptState || 'sent';
    if ((floweraReceiptRank[state] ?? 0) < (floweraReceiptRank[current] ?? 0)
        && Number(item.dataset.lastMessageId || 0) > 0 && tick.dataset.forMessageId === item.dataset.lastMessageId) return;
    tick.removeAttribute('hidden');
    tick.dataset.receiptState = state;
    tick.dataset.forMessageId = item.dataset.lastMessageId || '';
    tick.textContent = state === 'sent' ? 'done' : 'done_all';
    tick.title = state === 'read' ? 'Dibaca' : (state === 'delivered' ? 'Sampai ke perangkat' : 'Terkirim');
    tick.classList.toggle('text-[#53BDEB]', state === 'read');
    tick.classList.toggle('text-light-on-surface-variant', state !== 'read');
  };
  window.floweraApplyReceipt = function (conversationId, state, lastMessageId) {
    const item = document.querySelector(`.chat-list-item[data-conv-id="${conversationId}"]`);
    if (item && Number(item.dataset.lastSenderId) === {{ $user->id }}) {
      if (!lastMessageId || Number(item.dataset.lastMessageId || 0) <= Number(lastMessageId)) {
        window.floweraSetListTick(item, state, true);
      }
    }
    if (Number(conversationId) === Number(window.__floweraCurrentConvId)) {
      document.querySelectorAll('#message-feed [data-message-id]').forEach((el) => {
        const mid = Number(el.dataset.messageId);
        if (!mid || (lastMessageId && mid > Number(lastMessageId))) return;
        const tick = el.querySelector('[data-msg-status]');
        if (!tick) return;
        const current = tick.dataset.receiptState || 'sent';
        if ((floweraReceiptRank[state] ?? 0) <= (floweraReceiptRank[current] ?? 0)) return;
        tick.dataset.receiptState = state;
        tick.textContent = state === 'sent' ? 'done' : 'done_all';
        tick.title = state === 'read' ? 'Dibaca' : 'Sampai ke perangkat';
        tick.classList.toggle('text-[#7DD3FC]', state === 'read');
        tick.classList.toggle('text-light-on-primary-container/75', state !== 'read');
      });
    }
  };
  const floweraTypingState = new Map();
  window.floweraApplyTyping = function (data) {
    if (!data || Number(data.user_id) === {{ $user->id }}) return;
    const cid = Number(data.conversation_id);
    const item = document.querySelector(`.chat-list-item[data-conv-id="${cid}"]`);
    const prevEl = item?.querySelector('[data-last-preview]');
    const sub = document.getElementById('chat-header-subtitle');
    const isCurrent = cid === Number(window.__floweraCurrentConvId);
    const existing = floweraTypingState.get(cid);
    if (existing?.timer) clearTimeout(existing.timer);
    if (!data.typing) {
      floweraTypingState.delete(cid);
      if (prevEl && existing) {
        prevEl.textContent = existing.previewText ?? prevEl.textContent;
        prevEl.classList.remove('text-light-primary', 'italic', 'font-semibold');
      }
      if (sub && isCurrent && existing?.subtitleText !== undefined) sub.textContent = existing.subtitleText;
      return;
    }
    const state = existing || {
      previewText: prevEl ? prevEl.textContent : '',
      subtitleText: sub && isCurrent ? sub.textContent : undefined,
    };
    if (prevEl) {
      if (!existing) state.previewText = prevEl.textContent;
      prevEl.textContent = 'sedang mengetik...';
      prevEl.classList.add('text-light-primary', 'italic', 'font-semibold');
    }
    if (sub && isCurrent) {
      if (!existing || state.subtitleText === undefined) state.subtitleText = sub.textContent;
      sub.textContent = 'sedang mengetik...';
    }
    state.timer = setTimeout(() => window.floweraApplyTyping({ ...data, typing: false }), 4000);
    floweraTypingState.set(cid, state);
  };
  window.floweraClearTyping = function (conversationId) {
    const state = floweraTypingState.get(Number(conversationId));
    if (state) window.floweraApplyTyping({ conversation_id: conversationId, user_id: -1, typing: false });
  };

  // A private/group conversation created after this page rendered
  // (e.g. a new private chat) has no list item yet. Build one so its
  // unread bold + count badge appear realtime instead of vanishing.
  function createChatListItem(c, append = false) {
    // Use the list container itself, not an existing item's parent:
    // when the server rendered an empty list ("Tidak ada obrolan
    // ditemukan") there is no item yet, and deriving the container
    // from one made realtime repopulation impossible without reload.
    const list = document.getElementById('chat-list-items')
      || document.querySelector('.chat-list-item')?.parentElement;
    if (!list) return null;
    list.querySelector('[data-empty-chat-list]')?.remove();
    const a = document.createElement('a');
    a.href = `/chat/${c.id}`;
    a.dataset.convId = c.id;
    a.dataset.unreadCount = 0;
    a.dataset.mentionUnreadCount = 0;
    a.className = 'chat-list-item w-full px-gutter-lg py-gutter-md flex items-center gap-gutter-md text-left transition-colors hover:bg-light-surface-container-low/60 dark:hover:bg-dark-surface-container/40';
    a.addEventListener('click', (e) => window.openConversation?.(e, Number(c.id), `/chat/${c.id}`));
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (ch) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
    a.innerHTML = `
      <div class="relative shrink-0">
        <span data-avatar${c.avatar_user_id ? ` data-user-avatar-id="${c.avatar_user_id}" data-avatar-state="${esc(c.avatar_state || 'idle')}"` : ''}
          class="w-12 h-12 text-title-md rounded-full ${c.is_group ? 'bg-light-primary-container text-light-on-primary' : 'bg-light-secondary-container text-light-on-secondary-container'} flex items-center justify-center font-headline shrink-0 overflow-hidden relative">
          <span aria-hidden="true">${esc(c.initials || 'FL')}</span>
          ${c.avatar_url ? `<img src="${esc(c.avatar_url)}" alt="${esc(c.name || '')}" loading="lazy" decoding="async" class="absolute inset-0 w-full h-full object-cover" onerror="this.remove()">` : ''}
        </span>
        <span data-online-dot class="absolute bottom-0 right-0 w-3.5 h-3.5 rounded-full bg-success border-2 border-light-surface-container-lowest hidden"></span>
      </div>
      <div class="flex-1 min-w-0">
        <div class="flex items-center justify-between gap-gutter-sm">
          <span data-chat-name class="text-title-md text-light-on-surface dark:text-dark-on-surface truncate">${esc(c.name || '')}</span>
          <span data-last-time class="text-body-sm text-light-on-surface-variant tabular-nums shrink-0">${esc(c.last_time || '')}</span>
        </div>
        <div class="flex items-center justify-between gap-gutter-sm mt-0.5">
          <p data-last-preview-wrap class="text-body-md text-light-on-surface-variant dark:text-dark-on-surface-variant truncate flex items-center gap-1">
            <span data-list-tick hidden class="material-symbols-outlined text-[16px] text-light-on-surface-variant shrink-0">done</span>
            <span data-last-preview class="truncate">${esc(c.preview || '')}</span>
          </p>
          <div data-unread-wrap class="flex items-center gap-1 shrink-0"></div>
        </div>
      </div>`;
    if (append) list.appendChild(a); else list.prepend(a);
    return a;
  }

  // Real-time Chat List Sync (handles mobile back/bfcache + live updates)
  async function refreshChatList() {
    try {
      const currentFilter = document.querySelector('[data-chat-filter]')?.dataset.chatFilter || 'all';
      const res = await fetch('{{ route('chat.poll-list') }}?filter=' + encodeURIComponent(currentFilter),
        { headers: { 'Accept': 'application/json' } });
      if (!res.ok) return;
      const data = await res.json();
      // Bulk-create in server order (newest first) when the list was
      // rendered empty; a single new chat still prepends on top.
      const bulkCreate = !document.querySelector('.chat-list-item');
      (data.conversations || []).forEach(c => {
        const item = document.querySelector(`.chat-list-item[data-conv-id="${c.id}"]`)
          || createChatListItem(c, bulkCreate);
        if (!item) return;
        const timeEl = item.querySelector('[data-last-time]');
        const prevEl = item.querySelector('[data-last-preview]');
        if (timeEl) timeEl.textContent = c.last_time;
        if (prevEl && !prevEl.classList.contains('italic')) prevEl.textContent = c.preview;
        item.dataset.lastMessageId = c.last_message_id || '';
        item.dataset.lastSenderId = c.last_sender_id || '';
        window.floweraSetListTick(item, c.last_receipt_state || 'sent',
          Number(c.last_sender_id) === {{ $user->id }});
        if (c.avatar_user_id && c.avatar_url) {
          window.floweraApplyAvatarState?.({
            user_id: c.avatar_user_id,
            avatar_state: c.avatar_state,
            avatar_url: c.avatar_url,
            avatar_animations: c.avatar_animations,
          });
        }
        const isOpenRoom = Number(c.id) === Number(window.__floweraCurrentConvId)
          && window.floweraRoomVisible();
        window.floweraSetChatItemUnread(item, isOpenRoom ? 0 : c.unread_count);
        window.floweraSetChatItemMention(item, isOpenRoom ? 0 : (c.mention_unread_count || 0));
      });
    } catch (e) {}
  }

  window.floweraRefreshChatList = refreshChatList;
  // An empty rendered list must heal itself immediately, not wait
  // for Pusher or a manual reload.
  if (!document.querySelector('.chat-list-item')) refreshChatList();
  window.addEventListener('pageshow', (e) => {
    if (e.persisted) refreshChatList();
  });
  // Chat list is updated by Pusher events; poll only as a slow
  // fallback while Pusher is disconnected.
  setInterval(() => { if (!window.floweraPusherConnected) refreshChatList(); }, 20000);

  // Real-time AJAX Send + Instant Chat Switch + Polling
  @if($activeConversation)
    const msgForm = document.getElementById('message-form');
    const msgInput = document.getElementById('message-input');
    const enterToSend = {{ $settings->enter_to_send ? 'true' : 'false' }};
    @php
      $initialGroupMembers = $activeConversation->isGroup()
          ? $activeConversation->participants->where('id', '!=', $user->id)->map(fn($p) => [
              'id' => $p->id,
              'name' => $p->name,
              'initials' => $p->initials,
              'avatar_url' => $p->avatar_url,
              'avatar_state' => $p->avatar_state,
              'avatar_animations' => $p->avatar_animation_urls,
              'division' => $p->division,
              'job_title' => $p->job_title,
              'group_role' => $p->pivot->role ?? 'member',
              'is_online' => (bool) $p->is_online,
              'last_seen_label' => $p->last_seen_at?->diffForHumans(),
          ])->values()
          : [];
    @endphp
    let currentConvId = {{ $activeConversation->id }};
    window.__floweraCurrentConvId = currentConvId;
    let currentIsGroup = {{ $activeConversation->isGroup() ? 'true' : 'false' }};
    let currentGroupMembers = @json($initialGroupMembers);
    let lastMsgId = {{ $messages->last()?->id ?? 0 }};

    // --- Composer draft per conversation ---
    // Typing must never be lost: not by a realtime/poll update, not
    // by an SPA re-render replacing the page, not by switching chats
    // or reloading. Drafts live on this device only, keyed by
    // user + conversation, and are cleared only after a send
    // actually succeeds.
    const draftKeyPrefix = 'flowera_draft_v1_{{ $user->id }}_';
    window.__floweraDraftKeyPrefix = draftKeyPrefix;
    const draftKey = (convId) => draftKeyPrefix + convId;
    function saveDraft(convId = currentConvId) {
      if (!msgInput || !convId) return;
      try {
        if (msgInput.value) localStorage.setItem(draftKey(convId), msgInput.value);
        else localStorage.removeItem(draftKey(convId));
      } catch (e) {}
    }
    function readDraft(convId) {
      try { return localStorage.getItem(draftKey(convId)) || ''; } catch (e) { return ''; }
    }
    function clearDraft(convId) {
      try { localStorage.removeItem(draftKey(convId)); } catch (e) {}
    }
    function resizeComposer() {
      if (!msgInput) return;
      msgInput.style.height = 'auto';
      msgInput.style.height = Math.min(msgInput.scrollHeight, 112) + 'px';
    }
    function restoreDraft(convId = currentConvId) {
      if (!msgInput) return;
      const draft = readDraft(convId);
      if (msgInput.value !== draft) msgInput.value = draft;
      resizeComposer();
    }
    window.__floweraSaveDraft = saveDraft;
    msgInput?.addEventListener('input', () => saveDraft());
    window.addEventListener('pagehide', () => saveDraft());
    document.addEventListener('visibilitychange', () => {
      if (document.visibilityState === 'hidden') saveDraft();
    });
    // Restore any draft left from before a reload / SPA re-render.
    restoreDraft();
    // Same for a picked-but-unsent attachment preview.
    window.restoreAttachmentPreview?.();

    const mentionPopover = document.getElementById('mention-popover');
    msgInput?.addEventListener('input', () => {
      if (!currentIsGroup || !mentionPopover) {
        mentionPopover?.setAttribute('hidden', '');
        return;
      }
      const val = msgInput.value;
      const match = val.match(/@([^\s@]*)$/);
      if (!match) {
        mentionPopover.setAttribute('hidden', '');
        return;
      }
      const q = match[1].toLowerCase();
      const allOption = ('all'.includes(q) || 'semua'.includes(q))
        ? [{ name: 'all', initials: '@', division: 'Mention semua anggota grup' }]
        : [];
      const filtered = [...allOption, ...currentGroupMembers.filter(m => m.name.toLowerCase().includes(q))];
      if (filtered.length === 0) {
        mentionPopover.setAttribute('hidden', '');
        return;
      }
      mentionPopover.innerHTML = filtered.map(m => `
        <button type="button" onpointerdown="event.preventDefault()" onclick="insertMention('${m.name.replace(/'/g, "\\'")}', ${m.id ?? 'null'})" class="w-full px-3 py-2 rounded-lg hover:bg-light-surface-container-low dark:hover:bg-dark-surface-container-high flex items-center gap-2.5 text-left cursor-pointer">
${avatarHtml(m.avatar_url, m.initials, m.name, 'w-7 h-7 text-label-sm', null, m.id, m.avatar_state)}
          <span class="min-w-0 flex-1">
            <span class="block text-body-sm font-semibold truncate">${m.name}</span>
            <span class="block text-label-sm text-light-on-surface-variant truncate">${m.division}</span>
          </span>
        </button>
      `).join('');
      mentionPopover.removeAttribute('hidden');
    });

    // Exact picks from the popover, sent with the message so the
    // server records mentions unambiguously (multi-word names).
    const selectedMentions = new Map(); // user_id -> name
    let selectedMentionAll = false;
    window.insertMention = function (name, userId = null) {
      if (!msgInput) return;
      msgInput.value = msgInput.value.replace(/@([^\s@]*)$/, `@${name} `);
      if (name === 'all') selectedMentionAll = true;
      else if (userId) selectedMentions.set(Number(userId), name);
      mentionPopover?.setAttribute('hidden', '');
      msgInput.dispatchEvent(new Event('input', { bubbles: true }));
      msgInput.focus();
    };
    function currentMentionSelection(body) {
      const ids = [...selectedMentions.entries()]
        .filter(([, name]) => body.includes('@' + name))
        .map(([id]) => id);
      return {
        ids,
        all: selectedMentionAll && /(?<![\w@])@all(?![\w])/i.test(body),
        mentions: ids.map(id => ({ user_id: id, name: selectedMentions.get(id) })),
      };
    }
    function clearMentionSelection() {
      selectedMentions.clear();
      selectedMentionAll = false;
    }

    const convCache = new Map();
    // Messages that arrived while their room was hidden / not open.
    // They are merged into the feed when the room is opened, so a
    // badge in the list never points at a message missing in the room.
    const pendingMessages = new Map();
    function rememberPendingMessage(convId, m) {
      if (!m || !m.id) return;
      if (!pendingMessages.has(convId)) pendingMessages.set(convId, new Map());
      pendingMessages.get(convId).set(m.id, m);
    }
    function renderedMessageIds() {
      return [...feed.querySelectorAll('[data-message-id]')]
        .map(el => Number(el.dataset.messageId)).filter(Boolean);
    }
    function renderedMaxMessageId() {
      const ids = renderedMessageIds();
      return ids.length ? Math.max(...ids) : 0;
    }
    // Merge messages into the feed in id order, without duplicates.
    // lastMsgId only advances for messages actually present in the DOM.
    function mergeMessages(messages) {
      let added = 0;
      const sorted = [...(messages || [])].sort((a, b) => a.id - b.id);
      for (const m of sorted) {
        if (!m || !m.id) continue;
        const albumBubble = m.album_id
          ? feed.querySelector(`[data-album-id="${CSS.escape(String(m.album_id))}"]`) : null;
        if (albumBubble && Number(albumBubble.dataset.messageId) !== Number(m.id)) {
          // Sibling of an album already on screen: refresh its grid
          // with the full attachment list, never a second bubble.
          let known = [];
          try { known = JSON.parse(albumBubble.dataset.albumItems || '[]'); } catch (e) {}
          const byId = new Map(known.map((a) => [String(a.id), a]));
          albumItemsOf(m).forEach((a) => byId.set(String(a.id), a));
          const merged = [...byId.values()].sort((a, b) =>
            ((a.position ?? 0) - (b.position ?? 0)) || (a.id - b.id));
          albumBubble.dataset.albumItems = JSON.stringify(merged);
          const grid = albumBubble.querySelector('[data-album-grid]');
          if (grid && merged.length > 1) {
            const tmp = document.createElement('div');
            tmp.innerHTML = albumGridHtml(merged, albumBubble.classList.contains('self-end'));
            grid.replaceWith(tmp.firstElementChild);
          } else if (merged.length > 1) {
            const tmp = document.createElement('div');
            tmp.innerHTML = albumGridHtml(merged, albumBubble.classList.contains('self-end'));
            albumBubble.insertBefore(tmp.firstElementChild, albumBubble.lastElementChild);
          }
          // Caption/reply ride on album position 0, which may
          // arrive after a sibling created the bubble.
          if (m.body && !albumBubble.querySelector('[data-album-caption]')) {
            const cap = document.createElement('p');
            cap.dataset.albumCaption = '1';
            cap.className = 'text-body-md text-pretty whitespace-pre-line break-words [overflow-wrap:anywhere]';
            cap.innerHTML = highlightMentions(m);
            albumBubble.insertBefore(cap, albumBubble.lastElementChild);
          }
          lastMsgId = Math.max(lastMsgId, m.id);
          pendingMessages.get(currentConvId)?.delete(m.id);
          continue;
        }
        if (!feed.querySelector(`[data-message-id="${m.id}"]`)) {
          const el = buildMessageElement(m);
          const next = [...feed.querySelectorAll('[data-message-id]')]
            .find(node => Number(node.dataset.messageId) > m.id);
          if (next) feed.insertBefore(el, next); else feed.appendChild(el);
          added++;
        }
        if (feed.querySelector(`[data-message-id="${m.id}"]`)) {
          lastMsgId = Math.max(lastMsgId, m.id);
          pendingMessages.get(currentConvId)?.delete(m.id);
        }
      }
      return added;
    }
    // Always pull the newest messages from the server and merge any
    // that are missing from the feed. Used every time a room opens,
    // including re-opening the conversation already previewed in the
    // list, so no reload is needed to see the latest message.
    async function syncConversationMessages(convId) {
      const pending = pendingMessages.get(convId);
      if (pending && convId === currentConvId) mergeMessages([...pending.values()]);
      const data = await fetchConvData(convId).catch(() => null);
      if (data && convId === currentConvId) mergeMessages(data.messages || []);
      // Catch up beyond the latest-40 window when the feed is behind.
      let guard = 0;
      while (convId === currentConvId && guard++ < 10) {
        const afterId = renderedMaxMessageId();
        const res = await fetch(`/chat/${convId}/poll?after_id=${afterId}&visible=1`, {
          headers: { 'Accept': 'application/json' },
        }).catch(() => null);
        if (!res || !res.ok) break;
        const poll = await res.json().catch(() => null);
        if (!poll) break;
        mergeMessages(poll.messages || []);
        if (!poll.has_more || !(poll.messages || []).length) break;
      }
      if (convId === currentConvId) {
        lastMsgId = Math.max(lastMsgId, renderedMaxMessageId());
        scrollFeedToBottom();
      }
    }

    async function fetchConvData(convId, peek = false) {
      const res = await fetch(`/chat/${convId}/data${peek ? '?peek=1' : ''}`, {
        headers: { 'Accept': 'application/json' },
      });
      if (!res.ok) return null;
      const data = await res.json();
      convCache.set(convId, { data, ts: Date.now() });
      return data;
    }

    document.querySelectorAll('.chat-list-item').forEach((item) => {
      const cid = Number(item.dataset.convId);
      const prefetch = () => {
        const c = convCache.get(cid);
        if (!c || (Date.now() - c.ts) > 15000) fetchConvData(cid, true).catch(() => {});
      };
      item.addEventListener('pointerenter', prefetch, { passive: true });
      item.addEventListener('touchstart', prefetch, { passive: true });
    });

    function applyConversationData(data, url, pushHistory) {
      // Keep the draft of the conversation we are leaving, then show
      // the draft (if any) of the conversation we are entering.
      if (Number(data.id) !== Number(currentConvId)) saveDraft(currentConvId);
      currentConvId = data.id;
      window.__floweraCurrentConvId = currentConvId;
      currentIsGroup = !!data.is_group;
      currentGroupMembers = data.group_members || [];
      mentionPopover?.setAttribute('hidden', '');
      lastMsgId = 0;

      // Update sidebar active state & clear unread badge
      document.querySelectorAll('.chat-list-item').forEach((el) => {
        const isTarget = Number(el.dataset.convId) === currentConvId;
        el.classList.toggle('bg-light-surface-container-low', isTarget);
        el.classList.toggle('dark:bg-dark-surface-container', isTarget);
        if (isTarget) window.floweraSetChatItemUnread(el, 0);
      });

      // Update header
      document.getElementById('chat-header-link').href = data.header_link;
      const avatarEl = document.getElementById('chat-header-avatar');
      avatarEl.innerHTML = avatarHtml(data.avatar_url, data.initials, data.name, 'w-10 h-10 text-title-md',
        currentIsGroup ? 'bg-light-primary-container text-light-on-primary' : 'bg-light-secondary-container text-light-on-secondary-container',
        data.avatar_user_id, data.avatar_state);
      document.getElementById('chat-header-name').textContent = data.name;
      document.getElementById('chat-header-subtitle').textContent =
        floweraTypingState.has(currentConvId) ? 'sedang mengetik...' : data.subtitle;
      document.getElementById('chat-info-btn').href = data.header_link;
      document.getElementById('chat-info-label').textContent = currentIsGroup ? 'Info Grup' : 'Info Kontak';
      document.getElementById('chat-menu-info-link').href = data.header_link;
      document.getElementById('chat-menu-info-link').textContent = currentIsGroup ? 'Info grup' : 'Info kontak';

      // Update forms & search
      window.closeChatSearch?.();
      document.getElementById('chat-mute-form').action = `/chat/${currentConvId}/mute`;
      document.getElementById('chat-mute-label').textContent = data.participant.is_muted ? 'Bunyikan notifikasi' : 'Bisukan notifikasi';
      document.getElementById('chat-favorite-form').action = `/chat/${currentConvId}/favorite`;
      document.getElementById('chat-favorite-label').textContent = data.participant.is_favorite ? 'Hapus dari favorit' : 'Tambah ke favorit';
      document.getElementById('chat-archive-form').action = `/chat/${currentConvId}/archive`;
      document.getElementById('chat-archive-label').textContent = data.participant.is_archived ? 'Keluarkan dari arsip' : 'Arsipkan chat';
      document.getElementById('chat-unread-form').action = `/chat/${currentConvId}/unread`;
      document.getElementById('chat-clear-form').action = `/chat/${currentConvId}/clear`;
      document.getElementById('chat-delete-form').action = `/chat/${currentConvId}`;
      if (msgForm) msgForm.action = `/chat/${currentConvId}/messages`;

      // Render messages
      feed.innerHTML = `<div class="self-center px-gutter-md py-gutter-xs rounded-full bg-light-surface-container-lowest dark:bg-dark-surface-container border border-light-outline-variant/50 text-label-md text-light-on-surface-variant shadow-sm">Hari ini</div>`;
      mergeMessages(data.messages || []);
      const pending = pendingMessages.get(currentConvId);
      if (pending) mergeMessages([...pending.values()]);
      lastMsgId = Math.max(lastMsgId, renderedMaxMessageId());
      scrollFeedToBottom();
      clearReply();
      clearMentionSelection();
      const attInput = document.getElementById('attachment-input');
      if (attInput) attInput.value = '';
      // Preview belongs to its conversation: hidden while away,
      // restored (file re-attached) when returning to it.
      window.restoreAttachmentPreview?.();
      restoreDraft(currentConvId);
      roomDropdown?.setAttribute('hidden', '');

      if (pushHistory) {
        history.pushState({ convId: currentConvId }, '', url);
      }
    }

    function showRoomOnMobile() {
      if (window.innerWidth >= 1024) return;
      const main = document.getElementById('chat-room-main');
      main?.classList.remove('hidden');
      main?.classList.add('fixed', 'inset-0', 'z-40', 'flex');
      if (main) main.style.zIndex = '40';
      document.querySelector('section')?.classList.add('hidden');
      document.getElementById('mobile-bottom-nav')?.classList.add('hidden');
    }
    function showListOnMobile() {
      if (window.innerWidth >= 1024) return;
      const main = document.getElementById('chat-room-main');
      main?.classList.add('hidden');
      main?.classList.remove('fixed', 'inset-0', 'z-40', 'flex');
      if (main) main.style.zIndex = '';
      document.querySelector('section')?.classList.remove('hidden');
      document.getElementById('mobile-bottom-nav')?.classList.remove('hidden');
    }

    function markCurrentConversationRead() {
      const item = document.querySelector(`.chat-list-item[data-conv-id="${currentConvId}"]`);
      window.floweraSetChatItemUnread(item, 0);
      fetch(`/chat/${currentConvId}/read`, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
      }).catch(() => {});
    }
    window.__floweraMarkCurrentRead = markCurrentConversationRead;
    // Desktop list route shows the room pane next to the list, so the
    // previewed conversation really is on screen there.
    if (window.innerWidth >= 1024 && window.floweraRoomVisible()) {
      markCurrentConversationRead();
    }

    window.openConversation = async function (event, convId, url, pushHistory = true) {
      if (event) event.preventDefault();
      if (convId === currentConvId && pushHistory) {
        // Re-opening the previewed conversation: the feed may be
        // stale (messages arrived while only the list was visible),
        // so sync from the server instead of just showing the room.
        showRoomOnMobile();
        await syncConversationMessages(convId);
        markCurrentConversationRead();
        return false;
      }

      const cached = convCache.get(convId);
      if (cached && (Date.now() - cached.ts) < 15000) {
        applyConversationData(cached.data, url, pushHistory);
        showRoomOnMobile();
        window.subscribeConvChannel?.(convId);
        // Cached data can be stale: merge the newest server messages
        // into the feed (no duplicates) before marking read.
        await syncConversationMessages(convId);
        markCurrentConversationRead();
        return false;
      }

      const data = await fetchConvData(convId);
      if (!data) {
        window.location.href = url;
        return false;
      }
      applyConversationData(data, url, pushHistory);
      showRoomOnMobile();
      window.subscribeConvChannel?.(convId);
      await syncConversationMessages(convId);
      markCurrentConversationRead();
      return false;
    };

    // Clicking a group member's NAME opens the private chat with them
    // (existing conversation reused, created + worker-registered if new).
    let openingPrivateFor = null;
    window.openPrivateChat = async function (userId) {
      userId = Number(userId);
      if (!userId || userId === {{ $user->id }} || openingPrivateFor === userId) return false;
      openingPrivateFor = userId;
      document.getElementById('user-info-modal')?.setAttribute('hidden', '');
      try {
        const res = await fetch('{{ route('chat.start-private') }}', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
          body: JSON.stringify({ user_id: userId }),
        });
        const data = await res.json().catch(() => null);
        if (res.ok && data?.conversation_id) {
          await window.openConversation(null, data.conversation_id, data.url || `/chat/${data.conversation_id}`);
          openingPrivateFor = null;
          return false;
        }
      } catch (e) {}
      openingPrivateFor = null;
      return false;
    };

    // Clicking a group member's AVATAR shows their info panel instead.
    window.openUserInfo = function (userId) {
      userId = Number(userId);
      const member = (currentGroupMembers || []).find((m) => Number(m.id) === userId);
      if (!member) return false;
      const modal = document.getElementById('user-info-modal');
      if (!modal) return false;
      document.getElementById('user-info-avatar').innerHTML =
        avatarHtml(member.avatar_url, member.initials, member.name, 'w-24 h-24 text-display-lg', null, member.id, member.avatar_state);
      document.getElementById('user-info-name').textContent = member.name;
      const roleBits = [member.job_title, member.division].filter(Boolean);
      if (member.group_role === 'admin') roleBits.push('Admin Grup');
      document.getElementById('user-info-role').textContent = roleBits.join(' • ');
      const statusEl = document.getElementById('user-info-status');
      statusEl.textContent = member.is_online
        ? 'online'
        : ('terakhir dilihat ' + (member.last_seen_label || 'baru saja'));
      statusEl.className = 'text-body-sm ' + (member.is_online ? 'text-success font-semibold' : 'text-light-on-surface-variant');
      const chatBtn = document.getElementById('user-info-chat-btn');
      chatBtn.onclick = () => window.openPrivateChat(member.id);
      modal.removeAttribute('hidden');
      return false;
    };
    document.getElementById('user-info-modal')?.addEventListener('click', (e) => {
      if (e.target.id === 'user-info-modal') e.target.setAttribute('hidden', '');
    });

    window.addEventListener('popstate', (e) => {
      if (e.state?.convId) {
        window.openConversation(null, e.state.convId, `/chat/${e.state.convId}`, false);
      } else {
        showListOnMobile();
      }
    });

    if (msgInput) {
      msgInput.addEventListener('input', resizeComposer);
      msgInput.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
          const isMobile = window.innerWidth < 1024;
          if (!enterToSend || isMobile || e.shiftKey) {
            return; // Allow newline
          }
          e.preventDefault();
          msgForm?.requestSubmit();
        }
      });
    }

    let oldestMsgId = {{ $messages->first()?->id ?? 0 }};
    let isLoadingOlder = false;
    let hasMoreOlder = {{ $messages->count() >= 40 ? 'true' : 'false' }};

    // Infinite scroll up to load older messages
    feed?.addEventListener('scroll', async () => {
      if (feed.scrollTop < 60 && hasMoreOlder && !isLoadingOlder && oldestMsgId > 0) {
        isLoadingOlder = true;
        const prevHeight = feed.scrollHeight;
        try {
          const res = await fetch(`/chat/${currentConvId}/messages?before_id=${oldestMsgId}&limit=30`, {
            headers: { 'Accept': 'application/json' },
          });
          if (res.ok) {
            const data = await res.json();
            const older = data.messages || [];
            hasMoreOlder = !!data.has_more;
            if (older.length > 0) {
              oldestMsgId = older[0].id;
              const datePill = feed.firstElementChild;
              const seenOlderAlbums = new Set(
                [...feed.querySelectorAll('[data-album-id]')].map((n) => n.dataset.albumId));
              older.forEach((m) => {
                if (m.album_id && seenOlderAlbums.has(String(m.album_id))) return;
                if (m.album_id) seenOlderAlbums.add(String(m.album_id));
                if (feed.querySelector(`[data-message-id="${m.id}"]`)) return;
                const el = buildMessageElement(m);
                if (datePill && datePill.nextSibling) {
                  feed.insertBefore(el, datePill.nextSibling);
                } else {
                  feed.appendChild(el);
                }
              });
              feed.scrollTop = feed.scrollHeight - prevHeight;
            }
          }
        } catch (e) {}
        isLoadingOlder = false;
      }
    });

    // Optimistic UI Send + Retry on failure.
    // Multi-media: one WhatsApp album bubble, all files upload in
    // parallel with aggregate progress; caption/reply/mentions ride
    // on the first file. A failed tile keeps its own "Kirim ulang"
    // without repeating the files that already succeeded.
    let isSendingMessage = false;
    msgForm?.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (isSendingMessage) return;

      document.getElementById('send-error')?.setAttribute('hidden', '');
      const bodyVal = (msgInput?.value || '').trim();
      // Only attachments picked in THIS conversation ride along; a
      // stale preview from another chat must never block a text send.
      const attachmentState = window.__floweraAttachmentPreview;
      const pickedItems = (window.__floweraAttachmentItems
        && (!attachmentState?.convId || Number(attachmentState.convId) === Number(currentConvId)))
        ? window.__floweraAttachmentItems().slice() : [];
      if (!bodyVal && !pickedItems.length) return;

      isSendingMessage = true;
      const sendingConvId = currentConvId;
      const sendingBody = msgInput?.value || '';
      const mentionSelection = currentIsGroup
        ? currentMentionSelection(bodyVal) : { ids: [], all: false, mentions: [] };
      const replyToIdVal = document.getElementById('reply-to-id')?.value || '';
      const replyState = replyToIdVal ? {
        id: Number(replyToIdVal),
        sender: document.getElementById('reply-sender')?.textContent || '',
        text: document.getElementById('reply-text')?.textContent || 'Lampiran',
      } : null;
      const actionUrl = msgForm.action;
      const CHUNK_THRESHOLD = 512 * 1024; // >512 KB: chunked (direct dies with 413 at hosting post_max_size)

      const albumId = pickedItems.length > 1
        ? (window.crypto?.randomUUID ? window.crypto.randomUUID()
          : 'album-' + Date.now() + '-' + Math.random().toString(36).slice(2))
        : null;
      const jobs = (pickedItems.length ? pickedItems : [null]).map((item, index) => ({
        item,
        index,
        pct: 0,
        message: null,
        file: item?.file || null,
        clientId: (window.crypto?.randomUUID ? window.crypto.randomUUID()
          : 'web-' + Date.now() + '-' + Math.random().toString(36).slice(2)) + '-' + index,
        done: false,
        aborted: false,
        abortController: null,
        tempEl: null,
        progressWrap: null,
      }));

      // One temporary album bubble for every picked file.
      const tempMsg = {
        id: 'temp-' + Date.now(),
        is_mine: true,
        sender_name: @json($user->name),
        sender_initials: @json($user->initials),
        sender_id: {{ $user->id }},
        sender_avatar_url: @json($user->avatar_url),
        sender_avatar_state: @json($user->avatar_state),
        body: bodyVal || null,
        reply_to: replyState
          ? { id: replyState.id, sender_name: replyState.sender, body: replyState.text } : null,
        mentions: mentionSelection.mentions,
        mentioned_user_ids: mentionSelection.ids,
        mention_all: mentionSelection.all,
        album_id: albumId,
        album_attachments: pickedItems.map((item, i) => ({
          id: 'temp-' + i, url: item.url, name: item.file.name,
          type: attachmentMimeOf(item.file.type, item.file.name), position: i,
        })),
        attachment_name: pickedItems[0]?.file.name || null,
        attachment_url: pickedItems[0]?.url || null,
        attachment_type: pickedItems[0] ? attachmentMimeOf(pickedItems[0].file.type, pickedItems[0].file.name) : null,
        time: new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }).replace(':', '.'),
        status: 'sending',
      };
      let tempEl;
      try {
        tempEl = buildMessageElement(tempMsg);
      } catch (err) {
        // Never leave the composer locked or the text lost because
        // the optimistic bubble failed to render.
        isSendingMessage = false;
        const errEl = document.getElementById('send-error');
        if (errEl) {
          errEl.textContent = 'Pesan belum terkirim: ' + (err?.message || 'terjadi kesalahan') + '. Teks Anda tetap tersimpan, coba kirim lagi.';
          errEl.removeAttribute('hidden');
        }
        saveDraft(currentConvId);
        return;
      }
      jobs.forEach((job) => { job.tempEl = tempEl; });
      let albumProgressWrap = null;
      if (pickedItems.length) {
        albumProgressWrap = document.createElement('div');
        albumProgressWrap.className = 'mt-1.5 flex items-center gap-2 text-label-sm';
        albumProgressWrap.innerHTML = `<div class="flex-1 h-1.5 rounded-full bg-white/25 overflow-hidden"><div data-upload-bar class="h-full bg-white transition-all" style="width:0%"></div></div><span data-upload-pct>0%</span><button type="button" data-upload-cancel class="underline cursor-pointer">Batal</button>`;
        tempEl.appendChild(albumProgressWrap);
        albumProgressWrap.querySelector('[data-upload-cancel]').onclick = () => {
          jobs.forEach((job) => {
            if (!job.done) { job.aborted = true; job.abortController?.abort(); }
          });
          if (!jobs.some((job) => job.done)) tempEl.remove();
        };
      }
      feed.appendChild(tempEl);
      scrollFeedToBottom(true);

      msgForm.reset();
      clearMentionSelection();
      if (msgInput) msgInput.style.height = 'auto';
      // Keep the mobile keyboard open after sending (WhatsApp-style).
      msgInput?.focus();
      clearReply();
      document.getElementById('attachment-preview')?.setAttribute('hidden', '');
      if (msgInput) msgInput.placeholder = 'Ketik pesan';

      const setProgress = (job, pct, label) => {
        job.pct = pct;
        if (!albumProgressWrap) return;
        const total = Math.round(jobs.reduce((sum, j) => sum + (j.done ? 100 : j.pct), 0) / jobs.length);
        albumProgressWrap.querySelector('[data-upload-bar]').style.width = total + '%';
        albumProgressWrap.querySelector('[data-upload-pct]').textContent =
          label && jobs.length === 1 ? label : (total + '%');
      };
      const finalizeAlbum = () => {
        if (!jobs.every((job) => job.done || job.aborted)) return false;
        const messages = jobs.filter((job) => job.done && job.message)
          .map((job) => job.message);
        tempEl.remove();
        if (sendingConvId === currentConvId && messages.length) {
          mergeMessages(messages);
          lastMsgId = Math.max(lastMsgId, ...messages.map((m) => m.id));
          const last = messages[messages.length - 1];
          const item = document.querySelector(`.chat-list-item[data-conv-id="${sendingConvId}"]`);
          if (item) {
            const prevEl = item.querySelector('[data-last-preview]');
            if (prevEl) prevEl.textContent = bodyVal || ('📎 ' + (last.attachment_name || 'Lampiran'));
            const timeEl = item.querySelector('[data-last-time]');
            if (timeEl) timeEl.textContent = last.time;
            item.dataset.lastMessageId = last.id;
            item.dataset.lastSenderId = {{ $user->id }};
            const tick = item.querySelector('[data-list-tick]');
            if (tick) delete tick.dataset.receiptState;
            window.floweraSetListTick(item, last.receipt_state || 'sent', true);
            item.parentElement?.prepend(item);
          }
          scrollFeedToBottom(true);
        }
        return true;
      };
      const finishJob = (job, message) => {
        job.done = true;
        job.message = message;
        job.pct = 100;
        if (job.item) window.__floweraRemoveSentAttachment?.(job.item.id);
        const tile = tempEl.querySelector(`[data-album-tile-wrap="temp-${job.index}"]`);
        tile?.querySelector('[data-tile-failed]')?.remove();
        setProgress(job, 100);
        finalizeAlbum();
      };
      const failJob = (job, err) => {
        setProgress(job, job.pct, 'Gagal');
        const tile = tempEl.querySelector(`[data-album-tile-wrap="temp-${job.index}"]`);
        if (tile && !tile.querySelector('[data-tile-failed]')) {
          const overlay = document.createElement('button');
          overlay.type = 'button';
          overlay.dataset.tileFailed = '1';
          overlay.className = 'absolute inset-0 bg-black/60 text-white text-label-sm flex flex-col items-center justify-center gap-1 cursor-pointer z-10';
          overlay.innerHTML = '<span class="material-symbols-outlined">error</span><span data-tile-error class="px-2 text-center"></span>Gagal • Kirim ulang';
          overlay.querySelector('[data-tile-error]').textContent = err?.message || 'Upload gagal';
          overlay.onclick = async () => {
            if (job.retrying) return;
            job.retrying = true;
            job.aborted = false;
            overlay.remove();
            try { await sendJob(job); } catch (e2) { failJob(job, e2); }
            job.retrying = false;
            afterJobs();
          };
          tile.appendChild(overlay);
        } else if (!tile) {
          const statusEl = tempEl.querySelector('[data-msg-status]');
          if (statusEl) {
            statusEl.innerHTML = `<span class="text-light-error-container text-label-sm cursor-pointer underline"></span>`;
            statusEl.firstElementChild.textContent = (err?.message || 'Upload gagal') + ' • Kirim ulang';
            statusEl.onclick = async () => {
              try { await sendJob(job); } catch (e2) { failJob(job, e2); }
              afterJobs();
            };
          }
        }
      };

      const sendDirect = (job) => new Promise((resolve, reject) => {
        const fd = new FormData();
        if (job.index === 0) {
          fd.append('body', sendingBody);
          if (replyState) fd.append('reply_to_id', String(replyState.id));
          mentionSelection.ids.forEach((id) => fd.append('mentioned_user_ids[]', String(id)));
          if (mentionSelection.all) fd.append('mention_all', '1');
        }
        fd.append('client_message_id', job.clientId);
        if (albumId) {
          fd.append('album_id', albumId);
          fd.append('album_position', String(job.index));
          fd.append('album_total', String(jobs.length));
        }
        if (job.file) fd.append('attachment', job.file, job.file.name);
        const xhr = new XMLHttpRequest();
        job.abortController = { abort: () => xhr.abort() };
        xhr.open('POST', actionUrl);
        xhr.setRequestHeader('X-CSRF-TOKEN', csrfToken);
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.upload.onprogress = (ev) => {
          if (ev.lengthComputable) setProgress(job, Math.round((ev.loaded / ev.total) * 100));
        };
        xhr.onload = () => {
          let data = null;
          try { data = JSON.parse(xhr.responseText); } catch (e) {}
          if (xhr.status >= 200 && xhr.status < 300 && data?.message) resolve(data.message);
          else {
            const detail = data?.error
              || (data?.errors ? Object.values(data.errors).flat()[0] : null)
              || (xhr.status === 413 ? 'File terlalu besar untuk sekali kirim di hosting ini.' : null)
              || (xhr.status === 419 ? 'Sesi kedaluwarsa, muat ulang halaman lalu coba lagi.' : null)
              || data?.message || ('Gagal mengirim (HTTP ' + xhr.status + ')');
            reject(new Error(detail));
          }
        };
        xhr.onerror = () => reject(new Error('Koneksi terputus saat mengirim, coba lagi.'));
        xhr.onabort = () => reject(new Error('Dibatalkan'));
        xhr.send(fd);
      });

      const sendChunked = async (job) => {
        const file = job.file;
        job.abortController = new AbortController();
        const signal = job.abortController.signal;
        // 1 MiB chunks stay under shared-hosting PHP upload limits (live-verified).
        const chunkSize = 1024 * 1024; // 1 MiB, matches server
        const totalChunks = Math.ceil(file.size / chunkSize);
        const resumeKey = `flowera_upload_${sendingConvId}_${file.name}_${file.size}_${file.lastModified}`;
        let savedUploadId = null;
        try { savedUploadId = localStorage.getItem(resumeKey); } catch (e) {}
        const readJson = async (res) => {
          const text = await res.text();
          try { return JSON.parse(text); } catch (e) { return null; }
        };
        const httpError = (res, data, fallback) => new Error(
          data?.error
          || (data?.errors ? Object.values(data.errors).flat()[0] : null)
          || (res.status === 413 ? 'Potongan file ditolak hosting (terlalu besar).' : null)
          || (res.status === 419 ? 'Sesi kedaluwarsa, muat ulang halaman lalu coba lagi.' : null)
          || (fallback + ' (HTTP ' + res.status + ')'));
        const doInit = async (uploadId) => {
          const res = await fetch(`/uploads/chunked/${sendingConvId}/init`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
            body: JSON.stringify({
              original_name: file.name,
              mime_type: file.type || 'application/octet-stream',
              total_size: file.size,
              total_chunks: totalChunks,
              caption: job.index === 0 ? (bodyVal || null) : null,
              mentioned_user_ids: job.index === 0 ? mentionSelection.ids : [],
              mention_all: job.index === 0 ? mentionSelection.all : false,
              reply_to_id: job.index === 0 && replyState ? replyState.id : null,
              album_id: albumId,
              album_position: albumId ? job.index : null,
              album_total: albumId ? jobs.length : null,
              upload_id: uploadId || null,
            }),
            signal,
          });
          return { res, data: await readJson(res) };
        };
        let { res: initRes, data: initData } = await doInit(savedUploadId);
        if (!initRes.ok && savedUploadId) {
          // Stale resume id (expired or old chunk size): start fresh.
          try { localStorage.removeItem(resumeKey); } catch (e) {}
          ({ res: initRes, data: initData } = await doInit(null));
        }
        if (!initRes.ok || !initData?.upload_id) throw httpError(initRes, initData, 'Gagal memulai upload');
        try { localStorage.setItem(resumeKey, initData.upload_id); } catch (e) {}
        const alreadyReceived = new Set(initData.received_chunks || []);
        for (let i = 0; i < totalChunks; i++) {
          if (job.aborted) throw new Error('Dibatalkan');
          if (!alreadyReceived.has(i)) {
            let lastErr = null;
            for (let attempt = 0; attempt < 4; attempt++) {
              if (attempt > 0) await new Promise((r) => setTimeout(r, attempt * 1500));
              if (job.aborted) throw new Error('Dibatalkan');
              try {
                const start = i * chunkSize;
                const fd = new FormData();
                fd.append('chunk_index', String(i));
                fd.append('chunk', file.slice(start, Math.min(start + chunkSize, file.size)), 'chunk.part');
                const cRes = await fetch(`/uploads/chunked/${initData.upload_id}/chunk`, {
                  method: 'POST',
                  headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                  body: fd,
                  signal,
                });
                if (!cRes.ok) throw httpError(cRes, await readJson(cRes), 'Gagal mengupload potongan ke-' + (i + 1));
                lastErr = null;
                break;
              } catch (err) {
                if (job.aborted || err?.name === 'AbortError') throw new Error('Dibatalkan');
                lastErr = err;
              }
            }
            if (lastErr) throw lastErr;
          }
          setProgress(job, Math.round(((i + 1) / totalChunks) * 100));
        }
        // Complete is idempotent server-side, so retrying is safe.
        let compErr = null;
        for (let attempt = 0; attempt < 3; attempt++) {
          if (attempt > 0) await new Promise((r) => setTimeout(r, attempt * 2000));
          try {
            const compRes = await fetch(`/uploads/chunked/${initData.upload_id}/complete`, {
              method: 'POST',
              headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
              signal,
            });
            const compData = await readJson(compRes);
            if (!compRes.ok || !compData?.message) throw httpError(compRes, compData, 'Gagal menggabungkan file');
            try { localStorage.removeItem(resumeKey); } catch (e) {}
            return compData.message;
          } catch (err) {
            if (job.aborted || err?.name === 'AbortError') throw new Error('Dibatalkan');
            compErr = err;
          }
        }
        throw compErr || new Error('Gagal menggabungkan file');
      };

      const sendJob = async (job) => {
        setProgress(job, 0, '0%');
        if (job.file && job.file.size > 100 * 1024 * 1024 * 1024) {
          throw new Error('File terlalu besar: ' + (job.file.size / 1073741824).toFixed(1)
            + ' GB. Batas upload Flowera adalah 100 GB per file.');
        }
        if (job.file) {
          const ext = (job.file.name.split('.').pop() || '').toLowerCase();
          const supported = ['mp4','mov','webm','mkv','avi','m4v','3gp','mpg','mpeg','wmv','flv',
            'jpg','jpeg','png','gif','webp','heic','heif','bmp','avif',
            'mp3','wav','ogg','m4a','aac','flac',
            'pdf','doc','docx','xls','xlsx','ppt','pptx','txt','csv','md',
            'zip','rar','7z','tar','gz'];
          if (ext && job.file.name.includes('.') && !supported.includes(ext)) {
            throw new Error('Format file .' + ext + ' tidak didukung. Format yang didukung: video (mp4, mov, webm, mkv), gambar, audio, dokumen, dan arsip (zip/rar/7z).');
          }
        }
        let message;
        if (job.file && job.file.size > CHUNK_THRESHOLD) {
          message = await sendChunked(job);
        } else {
          try {
            message = await sendDirect(job);
          } catch (err) {
            // Hosting rejected even a small direct request (413):
            // retry the same file through chunked upload.
            if (!job.file || !/413|terlalu besar/i.test(err?.message || '')) throw err;
            message = await sendChunked(job);
          }
        }
        finishJob(job, message);
      };

      const afterJobs = () => {
        const remaining = jobs.filter((job) => !job.done && !job.aborted);
        if (!remaining.length) {
          clearDraft(sendingConvId);
          window.__floweraClearAttachmentState?.();
          return;
        }
        // Some files failed: caption draft + reply + remaining
        // preview come back so only the failures need a retry.
        if (sendingConvId === currentConvId && msgInput && !msgInput.value && sendingBody) {
          msgInput.value = sendingBody;
          saveDraft(sendingConvId);
          resizeComposer();
        }
        if (replyState && sendingConvId === currentConvId) {
          setReply(replyState.id, replyState.sender, replyState.text);
        }
        window.restoreAttachmentPreview?.();
      };

      // Files upload together in one album, with limited
      // concurrency so shared hosting is not overwhelmed by
      // up to 100 files at once. Aggregate progress and
      // per-tile retry are unchanged.
      const UPLOAD_CONCURRENCY = 4;
      let nextJobIndex = 0;
      const uploadWorker = async () => {
        while (nextJobIndex < jobs.length) {
          const job = jobs[nextJobIndex++];
          if (job.aborted) continue;
          try {
            await sendJob(job);
          } catch (err) {
            if (!job.aborted) failJob(job, err);
          }
        }
      };
      try {
        await Promise.all(Array.from(
          { length: Math.min(UPLOAD_CONCURRENCY, jobs.length) },
          () => uploadWorker()
        ));
      } catch (err) {
        const errEl = document.getElementById('send-error');
        if (errEl) {
          errEl.textContent = 'Pesan belum terkirim: ' + (err?.message || 'terjadi kesalahan') + '. Teks Anda tetap tersimpan, coba kirim lagi.';
          errEl.removeAttribute('hidden');
        }
      } finally {
        // The send lock must always release, whatever happened above.
        isSendingMessage = false;
        afterJobs();
      }
    });

    // Avatar <img> over initials; onerror removes the img so the
    // initials underneath show. Original file: animated WebP moves.
    function avatarHtml(url, initials, name, sizeClass, tone, userId, state) {
      const toneCls = tone || 'bg-light-secondary-container text-light-on-secondary-container';
      const img = url ? `<img src="${escapeHtml(url)}" alt="${escapeHtml(name || '')}" loading="lazy" decoding="async" class="absolute inset-0 w-full h-full object-cover" onerror="this.remove()">` : '';
      const tag = userId ? ` data-user-avatar-id="${userId}" data-avatar-state="${escapeHtml(state || 'idle')}"` : '';
      return `<span data-avatar${tag} class="${sizeClass} rounded-full ${toneCls} flex items-center justify-center font-headline shrink-0 overflow-hidden relative"><span data-avatar-initials aria-hidden="true">${escapeHtml(initials || 'FL')}</span>${img}</span>`;
    }

    // Swap every avatar image of one user when their animated-avatar
    // state changes (idle/working/building/waking/milestone).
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
      currentGroupMembers = (currentGroupMembers || []).map((m) =>
        m.id === data.user_id
          ? { ...m, avatar_url: data.avatar_url, avatar_state: data.avatar_state, avatar_animations: data.avatar_animations }
          : m);
      if (window.__floweraBootstrap) {
        const b = window.__floweraBootstrap;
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

    // WhatsApp album grid: max 4 tiles, last tile shows +N.
    function albumGridHtml(items, isMine) {
      const list = items || [];
      const extra = list.length - 4;
      const tiles = list.slice(0, 4).map((tile, i) => {
        const type = attachmentMimeOf(tile.type, tile.name);
        const name = escapeHtml(tile.name || 'Lampiran');
        const span = (list.length === 3 && i === 0) ? 'row-span-2 aspect-auto' : '';
        let inner = '';
        if (type.startsWith('image/')) {
          inner = `<button type="button" data-album-tile="${i}" class="block w-full h-full cursor-pointer"><img src="${tile.url}" alt="${name}" loading="lazy" class="w-full h-full object-cover">${i === 3 && extra > 0 ? `<span class="absolute inset-0 bg-black/55 text-white flex items-center justify-center text-title-lg font-semibold">+${extra}</span>` : ''}</button>`;
        } else if (type.startsWith('video/')) {
          inner = `<button type="button" data-album-tile="${i}" class="block w-full h-full cursor-pointer"><video muted playsinline preload="metadata" class="w-full h-full object-cover"><source src="${tile.url}" type="${escapeHtml(type)}"></video><span class="absolute inset-0 flex items-center justify-center text-white"><span class="material-symbols-outlined text-[34px] drop-shadow">play_circle</span></span>${i === 3 && extra > 0 ? `<span class="absolute inset-0 bg-black/55 text-white flex items-center justify-center text-title-lg font-semibold">+${extra}</span>` : ''}</button>`;
        } else {
          inner = `<a href="${tile.url}" download="${name}" class="flex flex-col items-center justify-center gap-1 w-full h-full px-2 text-center ${isMine ? 'bg-black/15 text-white' : 'bg-light-surface-container-low text-light-on-surface'}"><span class="material-symbols-outlined text-[26px]">description</span><span class="text-label-sm truncate w-full">${name}</span></a>`;
        }
        return `<div class="relative aspect-square rounded-lg overflow-hidden bg-black/80 ${span}" data-album-tile-wrap="${tile.id ?? i}">${inner}</div>`;
      }).join('');
      return `<div data-album-grid class="mb-2 grid grid-cols-2 gap-1 w-[280px] max-w-full">${tiles}</div>`;
    }
    function albumItemsOf(m) {
      if (m.album_attachments && m.album_attachments.length) return m.album_attachments;
      if (m.attachment_url) return [{ id: m.id, url: m.attachment_url, name: m.attachment_name, type: m.attachment_type }];
      return [];
    }

    function buildMessageElement(m) {
      const div = document.createElement('div');
      div.dataset.messageId = m.id;
      const albumItems = albumItemsOf(m);
      const isAlbum = !!m.album_id && albumItems.length > 1;
      if (m.album_id) {
        div.dataset.albumId = m.album_id;
        div.dataset.albumItems = JSON.stringify(albumItems);
      }
      div.dataset.replySender = m.is_mine ? 'Anda' : (m.sender_name || '');
      div.dataset.replyText = String(m.body || m.attachment_name || 'Lampiran').slice(0, 120);
      div.className = `group relative max-w-[85%] lg:max-w-lg min-w-0 break-words [overflow-wrap:anywhere] rounded-lg px-gutter-lg py-gutter-md shadow-sm ${m.is_mine ? 'self-end bg-light-primary-container text-light-on-primary rounded-tr-sm' : 'self-start bg-light-surface-container-lowest dark:bg-dark-surface-container text-light-on-surface rounded-tl-sm border border-light-outline-variant/40'}`;

      let html = '';
      if (!m.is_mine && currentIsGroup) {
        html += `<div class="flex items-center gap-1.5 mb-1"><button type="button" data-user-info-id="${m.sender_id}" title="Info ${escapeHtml(m.sender_name)}" onclick="window.openUserInfo(${m.sender_id})" class="shrink-0 rounded-full cursor-pointer hover:opacity-80 transition-opacity">${avatarHtml(m.sender_avatar_url, m.sender_initials, m.sender_name, 'w-5 h-5 text-[9px]', null, m.sender_id, m.sender_avatar_state)}</button><button type="button" data-private-user-id="${m.sender_id}" title="Chat private dengan ${escapeHtml(m.sender_name)}" onclick="window.openPrivateChat(${m.sender_id})" class="text-label-md text-light-primary text-left cursor-pointer hover:underline">${escapeHtml(m.sender_name)}</button></div>`;
      }
      if (m.reply_to) {
        html += `<div role="button" tabindex="0" data-reply-quote="${m.reply_to.id}" title="Lihat pesan asal" class="block px-gutter-md py-gutter-sm mb-gutter-sm rounded ${m.is_mine ? 'bg-black/15 border-l-4 border-white/70' : 'bg-light-surface-container-low border-l-4 border-light-primary'}"><p class="text-label-md">${escapeHtml(m.reply_to.sender_name)}</p><p class="text-body-sm truncate">${linkifyText(m.reply_to.body)}</p></div>`;
      }
      if (isAlbum) {
        html += albumGridHtml(albumItems, m.is_mine);
      } else if (m.attachment_expired || (m.album_expired_count > 0 && !albumItems.length)) {
        html += `<div class="mb-2 flex items-center gap-3 px-3 py-2.5 rounded-lg ${m.is_mine ? 'bg-black/15 text-white' : 'bg-light-surface-container-low text-light-on-surface'}"><span class="material-symbols-outlined text-[20px] shrink-0">schedule</span><div class="min-w-0 flex-1"><p class="text-body-sm font-semibold truncate">${escapeHtml(m.attachment_name || 'Lampiran')}</p><p class="text-label-sm opacity-80">File kedaluwarsa — file hanya tersimpan 7 hari</p></div></div>`;
      } else if (m.attachment_url) {
        const attType = attachmentMimeOf(m.attachment_type, m.attachment_name);
        const attName = escapeHtml(m.attachment_name || 'Lampiran');
        if (attType.startsWith('image/')) {
          html += `<div class="mb-2"><img src="${m.attachment_url}" alt="${attName}" onclick="window.openMediaViewer('image', '${m.attachment_url}', '${attName.replace(/'/g, "\\'")}')" class="max-h-64 w-full rounded-lg object-cover cursor-pointer hover:opacity-95 transition-opacity"></div>`;
        } else if (attType.startsWith('video/')) {
          html += `<div class="mb-2"><video controls playsinline preload="metadata" class="max-h-64 w-full rounded-lg bg-black"><source src="${m.attachment_url}" type="${escapeHtml(attType)}"></video></div>`;
        } else if (attType.startsWith('audio/')) {
          html += `<div class="mb-2"><audio controls preload="metadata" class="w-full max-w-xs"><source src="${m.attachment_url}" type="${escapeHtml(attType)}"></audio></div>`;
        } else {
          html += `<div class="mb-2"><a href="${m.attachment_url}" download="${attName}" class="flex items-center gap-3 px-3 py-2.5 rounded-lg ${m.is_mine ? 'bg-black/15 text-white hover:bg-black/25' : 'bg-light-surface-container-low text-light-on-surface hover:bg-light-surface-container'} transition-colors"><span class="w-9 h-9 rounded-lg ${m.is_mine ? 'bg-white/20 text-white' : 'bg-light-primary/10 text-light-primary'} flex items-center justify-center shrink-0"><span class="material-symbols-outlined text-[20px]">description</span></span><div class="min-w-0 flex-1"><p class="text-body-sm font-semibold truncate">${attName}</p><p class="text-label-sm opacity-80">Ketuk untuk mengunduh</p></div><span class="material-symbols-outlined text-[20px] shrink-0">download</span></a></div>`;
        }
      }
      if (m.body) {
        html += `<p data-album-caption class="text-body-md text-pretty whitespace-pre-line break-words [overflow-wrap:anywhere]">${highlightMentions(m)}</p>`;
      }
      let tickHtml = '';
      if (m.is_mine) {
        if (m.status === 'sending') {
          tickHtml = '<span data-msg-status class="material-symbols-outlined text-[15px] opacity-75" title="Mengirim">schedule</span>';
        } else {
          const state = m.receipt_state || (m.is_read ? 'read' : (m.is_delivered ? 'delivered' : 'sent'));
          const icon = state === 'sent' ? 'done' : 'done_all';
          const cls = state === 'read' ? 'text-[#7DD3FC]' : 'text-light-on-primary-container/75';
          const title = state === 'read' ? 'Dibaca' : (state === 'delivered' ? 'Sampai ke perangkat' : 'Terkirim');
          tickHtml = `<span data-msg-status data-receipt-state="${state}" class="material-symbols-outlined text-[16px] ${cls}" title="${title}">${icon}</span>`;
        }
      }
      const replyBtn = /^\d+$/.test(String(m.id))
        ? `<button type="button" data-reply-btn="${m.id}" title="Balas pesan" class="opacity-0 group-hover:opacity-100 transition-opacity cursor-pointer"><span class="material-symbols-outlined text-[15px]">reply</span></button>`
        : '';
      html += `<div class="flex items-center justify-end gap-1.5 mt-1">${replyBtn}<span class="text-body-sm tabular-nums">${m.time}</span>${tickHtml}</div>`;
      div.innerHTML = html;
      return div;
    }

    window.__floweraBuildMessageElement = buildMessageElement;

    function appendMessage(m) {
      if (feed.querySelector(`[data-message-id="${m.id}"]`)) return true;
      const wasAtBottom = (feed.scrollHeight - feed.scrollTop - feed.clientHeight) < 120;
      mergeMessages([m]);
      if (!feed.querySelector(`[data-message-id="${m.id}"]`)) return false;
      if (wasAtBottom || m.is_mine) {
        scrollFeedToBottom(true);
        document.getElementById('new-msg-pill')?.setAttribute('hidden', '');
      } else {
        document.getElementById('new-msg-pill')?.removeAttribute('hidden');
        scrollToBottomBtn?.removeAttribute('hidden');
      }
      return true;
    }

    // Turn http/https URLs in already-escaped HTML into clickable
    // links via placeholders, so mention highlighting never runs
    // inside a URL and URLs never land inside a mention span.
    // Sentence punctuation after a URL stays outside the link.
    function linkifyEscaped(html, spans) {
      html = String(html).replace(/[\uE000\uE001]/g, '');
      return html.replace(/https?:\/\/[^\s<]+/gi, (match) => {
        let url = match;
        let trailing = '';
        while (url) {
          const last = url.slice(-1);
          if ('.,;:!?…'.includes(last)) { trailing = last + trailing; url = url.slice(0, -1); continue; }
          const entity = ['&quot;', '&#39;', '&gt;', '&lt;'].find(en => url.endsWith(en));
          if (entity) { trailing = entity + trailing; url = url.slice(0, -entity.length); continue; }
          const pairs = { ')': '(', ']': '[', '}': '{' };
          if (pairs[last] && url.split(last).length > url.split(pairs[last]).length) {
            trailing = last + trailing; url = url.slice(0, -1); continue;
          }
          break;
        }
        if (!/^https?:\/\/[^/\s]+/i.test(url)) return match;
        const key = '\uE000' + spans.length + '\uE001';
        spans.push([key, `<a class="flowera-message-link" href="${url}" target="_blank" rel="noopener noreferrer">${url}</a>`]);
        return key + trailing;
      });
    }

    function linkifyText(text) {
      const spans = [];
      let html = linkifyEscaped(escapeHtml(text || ''), spans);
      spans.forEach(([key, anchor]) => { html = html.split(key).join(anchor); });
      return html;
    }

    function highlightMentions(m) {
      const spans = [];
      let html = linkifyEscaped(escapeHtml(m.body || ''), spans);
      const targets = [];
      if (m.mention_all) targets.push({ label: 'all', me: !m.is_mine });
      (m.mentions || []).forEach(t => targets.push({
        label: t.name, me: Number(t.user_id) === {{ $user->id }},
      }));
      targets.sort((a, b) => b.label.length - a.label.length);
      targets.forEach(t => {
        const pattern = new RegExp('(?<![\\w@])@' +
          escapeHtml(t.label).replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '(?![\\w])', 'gi');
        html = html.replace(pattern, (match) => {
          const cls = t.me
            ? 'mention-tag mention-me font-semibold text-light-primary dark:text-dark-primary bg-light-primary/15 dark:bg-dark-primary/20 rounded px-0.5'
            : 'mention-tag font-semibold text-light-primary dark:text-dark-primary';
          const key = '\uE000' + spans.length + '\uE001';
          spans.push([key, `<span class="${cls}">${match}</span>`]);
          return key;
        });
      });
      spans.forEach(([key, span]) => { html = html.split(key).join(span); });
      return html;
    }

    function escapeHtml(str) {
      return String(str ?? '').replace(/[&<>"']/g, s => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[s]));
    }

    const soundEnabled = {{ $settings->notification_sound ? 'true' : 'false' }};
    const soundType = @json($settings->notification_sound_type ?? 'chime');
    function playNotificationChime() {
      if (!soundEnabled) return;
      window.previewFloweraSound?.(soundType);
    }

    // Pusher Realtime Channels (no queue worker required)
    const pusherKey = @json(config('broadcasting.connections.pusher.key'));
    const pusherCluster = @json(config('broadcasting.connections.pusher.options.cluster', 'ap1'));
    let pusherConnected = false;
    window.floweraPusherConnected = false;
    let activeConvChannel = null;
    let typingTimer = null;
    let lastTypingSent = 0;

    if (window.Pusher && pusherKey) {
      try { window.__floweraPusher?.disconnect?.(); } catch (e) {}
      const pusher = new Pusher(pusherKey, {
        cluster: pusherCluster,
        authEndpoint: '/broadcasting/auth',
        auth: { headers: { 'X-CSRF-TOKEN': csrfToken } },
      });
      window.__floweraPusher = pusher;

      let wasDisconnected = false;
      pusher.connection.bind('state_change', (states) => {
        const nowConnected = states.current === 'connected';
        if (nowConnected && wasDisconnected) {
          if (!window.floweraRoomVisible()) {
            refreshChatList();
          } else {
          // Sync missed messages after temporary disconnect / airplane mode
          syncConversationMessages(currentConvId).catch(() => {});
          }
        }
        if (!nowConnected) wasDisconnected = true;
        pusherConnected = nowConnected;
        window.floweraPusherConnected = nowConnected;
        const badge = document.getElementById('pusher-debug-badge');
        if (badge) {
          badge.textContent = 'WS: ' + states.current;
          badge.className = `px-2 py-0.5 rounded-full text-label-sm font-mono ${pusherConnected ? 'bg-success-container text-on-success-container' : 'bg-warning-container text-on-warning-container'}`;
        }
      });
      pusher.connection.bind('error', (err) => {
        console.error('[FlowEra Pusher Error]', err);
      });

      pusher.subscribe('presence-flowera.online');

      const userChannel = pusher.subscribe('private-user.{{ $user->id }}');
      userChannel.bind('avatar.state', (data) => {
        window.floweraApplyAvatarState?.(data);
      });
      userChannel.bind('user.presence', (data) => {
        document.querySelectorAll(`[data-online-user-id="${data.user_id}"]`).forEach((dot) => {
          dot.classList.toggle('hidden', !data.is_online);
        });
        const subtitle = document.querySelector(`#chat-header-subtitle[data-presence-user-id="${data.user_id}"]`);
        if (subtitle && data.is_online) {
          subtitle.innerHTML = '<span class="text-success font-semibold">online • klik info kontak</span>';
        }
      });
      userChannel.bind('messages.delivered', (data) => {
        window.floweraApplyReceipt(data.conversation_id, 'delivered', data.last_message_id);
      });
      userChannel.bind('messages.read', (data) => {
        window.floweraApplyReceipt(data.conversation_id, 'read', data.last_message_id || null);
      });
      userChannel.bind('user.typing', (data) => {
        window.floweraApplyTyping(data);
      });
      userChannel.bind('message.sent', (data) => {
        const cid = data.conversation_id;
        const incoming = data.message && data.message.sender_id !== {{ $user->id }};
        if (incoming) {
          window.floweraClearTyping(cid);
          // Device received it: acknowledge so sender sees two ticks.
          fetch(`/chat/${cid}/delivered`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
            body: JSON.stringify({ last_message_id: data.message.id }),
          }).catch(() => {});
        }
        // The room only counts as read when it is actually visible.
        // On the mobile list page currentConvId still points at the
        // previewed conversation, but the user has not opened it.
        const roomVisible = cid === currentConvId && window.floweraRoomVisible();
        if (incoming && !roomVisible) rememberPendingMessage(cid, data.message);
        if (cid === currentConvId && incoming) {
          if (appendMessage(data.message)) lastMsgId = Math.max(lastMsgId, data.message.id);
          playNotificationChime();
          if (roomVisible) {
            fetch(`/chat/${currentConvId}/read`, {
              method: 'POST',
              headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
            }).catch(() => {});
          }
        }
        const item = document.querySelector(`.chat-list-item[data-conv-id="${cid}"]`);
        if (!item && incoming && !roomVisible) {
          // New private chat not in the list yet: poll-list creates
          // its item with bold + unread count.
          refreshChatList();
        }
        if (item && data.conversation_preview) {
          const timeEl = item.querySelector('[data-last-time]');
          const prevEl = item.querySelector('[data-last-preview]');
          if (timeEl) timeEl.textContent = data.conversation_preview.last_time;
          if (prevEl) {
            prevEl.textContent = data.conversation_preview.preview;
            prevEl.classList.remove('text-light-primary', 'italic', 'font-semibold');
          }
          item.dataset.lastMessageId = data.conversation_preview.message_id || data.message?.id || '';
          item.dataset.lastSenderId = data.conversation_preview.sender_id || '';
          const tick = item.querySelector('[data-list-tick]');
          if (tick) delete tick.dataset.receiptState;
          window.floweraSetListTick(item, data.conversation_preview.receipt_state || 'sent',
            Number(data.conversation_preview.sender_id) === {{ $user->id }});
          item.parentElement?.prepend(item);

          if (!roomVisible && data.conversation_preview.sender_id !== {{ $user->id }}) {
            if (cid !== currentConvId) playNotificationChime();
            // One unread bump per album, not per file: sibling album
            // events only refresh preview/time.
            const albumId = data.conversation_preview.album_id || data.message?.album_id;
            const albumPos = data.conversation_preview.album_position ?? data.message?.album_position;
            const seenAlbums = window.__floweraSeenUnreadAlbums ||= new Set();
            const albumKey = albumId ? `${cid}:${albumId}` : null;
            if (!albumKey || Number(albumPos || 0) === 0 || !seenAlbums.has(albumKey)) {
              if (albumKey) seenAlbums.add(albumKey);
              const current = Number(item.dataset.unreadCount || item.querySelector('[data-unread-badge]')?.textContent || 0);
              window.floweraSetChatItemUnread(item, current + 1);
            }
            const preview = data.conversation_preview || {};
            const taggedMe = preview.mention_all
              || (preview.mentioned_user_ids || []).map(Number).includes({{ $user->id }});
            if (taggedMe) {
              window.floweraSetChatItemMention(item,
                Number(item.dataset.mentionUnreadCount || 0) + 1);
            }
          } else if (roomVisible) {
            window.floweraSetChatItemUnread(item, 0);
          }
        }
      });

      window.subscribeConvChannel = function (convId) {
        if (activeConvChannel) {
          pusher.unsubscribe(activeConvChannel.name);
        }
        // Conversation channel carries typing + read receipts only;
        // messages arrive once via the per-user channel above.
        activeConvChannel = pusher.subscribe(`private-conversation.${convId}`);
        activeConvChannel.bind('messages.read', (data) => {
          window.floweraApplyReceipt(data.conversation_id, 'read', data.last_message_id || null);
        });
        activeConvChannel.bind('messages.delivered', (data) => {
          window.floweraApplyReceipt(data.conversation_id, 'delivered', data.last_message_id);
        });
        activeConvChannel.bind('user.typing', (data) => {
          window.floweraApplyTyping(data);
        });
        activeConvChannel.bind('client-typing', (data) => {
          window.floweraApplyTyping({ ...data, conversation_id: currentConvId, typing: true });
        });
      };

      window.subscribeConvChannel(currentConvId);

      let typingStopTimer = null;
      function sendTypingState(typing) {
        fetch(`/chat/${currentConvId}/typing`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
          body: JSON.stringify({ typing }),
        }).catch(() => {});
      }
      msgInput?.addEventListener('input', () => {
        const now = Date.now();
        if (msgInput.value.trim() && now - lastTypingSent > 2000) {
          lastTypingSent = now;
          sendTypingState(true);
        }
        if (typingStopTimer) clearTimeout(typingStopTimer);
        typingStopTimer = setTimeout(() => sendTypingState(false), 3000);
      });
      msgForm?.addEventListener('submit', () => {
        if (typingStopTimer) clearTimeout(typingStopTimer);
        lastTypingSent = 0;
        sendTypingState(false);
      });
    }

    document.addEventListener('visibilitychange', () => {
      if (window.floweraRoomVisible()) {
        syncConversationMessages(currentConvId)
          .then(() => markCurrentConversationRead())
          .catch(() => {});
      }
    });

    let lastToastKey = '';
    let toastTimer = null;
    const popupToastEl = document.getElementById('popup-notification');
    if (popupToastEl) {
      let startX = 0, startY = 0, curX = 0, curY = 0, dragging = false;
      const onStart = (x, y) => {
        dragging = true;
        startX = x; startY = y; curX = 0; curY = 0;
        popupToastEl.style.transition = 'none';
      };
      const onMove = (x, y) => {
        if (!dragging) return;
        curX = x - startX;
        curY = Math.min(0, y - startY);
        popupToastEl.style.transform = `translate(${curX}px, ${curY}px)`;
        popupToastEl.style.opacity = Math.max(0.2, 1 - (Math.abs(curX) + Math.abs(curY)) / 140);
      };
      const onEnd = () => {
        if (!dragging) return;
        dragging = false;
        popupToastEl.style.transition = '';
        if (Math.abs(curX) > 60 || curY < -40) {
          popupToastEl.style.transform = `translate(${curX > 0 ? 200 : (curX < 0 ? -200 : 0)}px, ${curY < -40 ? -120 : 0}px)`;
          popupToastEl.style.opacity = '0';
          if (toastTimer) clearTimeout(toastTimer);
          setTimeout(() => {
            popupToastEl.setAttribute('hidden', '');
            popupToastEl.style.transform = '';
            popupToastEl.style.opacity = '';
          }, 180);
        } else {
          popupToastEl.style.transform = '';
          popupToastEl.style.opacity = '';
        }
      };
      popupToastEl.addEventListener('touchstart', (e) => onStart(e.touches[0].clientX, e.touches[0].clientY), { passive: true });
      popupToastEl.addEventListener('touchmove', (e) => onMove(e.touches[0].clientX, e.touches[0].clientY), { passive: true });
      popupToastEl.addEventListener('touchend', onEnd);
      popupToastEl.addEventListener('mousedown', (e) => { if (!e.target.closest('a,button')) onStart(e.clientX, e.clientY); });
      window.addEventListener('mousemove', (e) => onMove(e.clientX, e.clientY));
      window.addEventListener('mouseup', onEnd);
    }
    setInterval(async () => {
      if (pusherConnected) return;
      if (!window.floweraRoomVisible()) {
        // On the list page the fallback only syncs badges/previews;
        // polling the hidden room would mark its messages read.
        refreshChatList();
        return;
      }
      try {
        const res = await fetch(`/chat/${currentConvId}/poll?after_id=${renderedMaxMessageId()}&visible=1`, {
          headers: { 'Accept': 'application/json' },
        });
        if (!res.ok) return;
        const data = await res.json();
        let hasIncoming = false;
        mergeMessages(data.messages || []);
        (data.messages || []).forEach(m => {
          if (!m.is_mine) hasIncoming = true;
        });
        if (data.has_more) await syncConversationMessages(currentConvId);
        if (hasIncoming) {
          fetch(`/chat/${currentConvId}/delivered`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
            body: JSON.stringify({ last_message_id: lastMsgId }),
          }).catch(() => {});
        }
        if (hasIncoming) playNotificationChime();

        @if($settings->popup_notifications)
        if (data.toast) {
          const toastKey = `${data.toast.conversation_id}-${data.toast.time}-${data.toast.body}`;
          if (toastKey !== lastToastKey) {
            lastToastKey = toastKey;
            if (!hasIncoming) playNotificationChime();
            document.getElementById('toast-sender').textContent = `Pesan Baru • ${data.toast.sender_name}`;
            document.getElementById('toast-time').textContent = data.toast.time;
            document.getElementById('toast-body').textContent = data.toast.body;
            document.getElementById('toast-link').href = `/chat/${data.toast.conversation_id}`;
            const toastEl = document.getElementById('popup-notification');
            toastEl?.removeAttribute('hidden');
            if (toastTimer) clearTimeout(toastTimer);
            toastTimer = setTimeout(() => toastEl?.setAttribute('hidden', ''), 3000);
          }
        }
        @endif
      } catch (err) {}
    }, 15000);
  @endif
})();
</script>
@endpush
