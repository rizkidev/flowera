@extends('layouts.app')
@section('title', "FlowEra — Info Grup {$conversation->name}")

@section('content')
@php
    $isGroupAdmin = $participant->role === 'admin' || $user->isAdmin();
    $onlineCount = $conversation->participants->where('is_online', true)->count();
@endphp

<div class="min-h-screen w-full grid grid-cols-1 lg:grid-cols-[64px_1fr_400px] bg-light-surface-container-lowest dark:bg-dark-surface">
  @include('partials.nav-rail', ['hideMobileBottomNav' => true])

  <!-- Center Pane: Active Group Chat Preview (Desktop) -->
  <main class="hidden lg:flex flex-col bg-light-surface-container-low dark:bg-dark-surface border-r border-light-outline-variant/60 min-h-screen">
    <header class="px-gutter-xl py-gutter-md bg-light-surface-container-lowest dark:bg-dark-surface-container-low border-b border-light-outline-variant/60 flex items-center justify-between">
      <a href="{{ route('chat.show', $conversation) }}" class="flex items-center gap-gutter-md hover:opacity-85">
@include('partials.avatar', ['url' => $conversation->displayAvatarUrlFor($user->id), 'initials' => $conversation->displayInitialsFor($user->id), 'alt' => $conversation->name, 'class' => 'w-10 h-10 text-title-md', 'tone' => 'bg-light-primary-container text-light-on-primary'])
        <div>
          <h2 class="text-title-md text-light-on-surface dark:text-dark-on-surface">{{ $conversation->name }}</h2>
          <p class="text-body-sm text-light-on-surface-variant">{{ $conversation->participants->count() }} anggota • <span class="text-success font-semibold">{{ $onlineCount }} online</span></p>
        </div>
      </a>
      <a href="{{ route('chat.show', $conversation) }}" class="inline-flex items-center gap-gutter-xs px-gutter-md py-gutter-xs rounded-full bg-light-primary text-light-on-primary text-label-md hover:bg-light-primary-container">
        <span class="material-symbols-outlined text-[16px]">chat</span>
        <span>Buka Ruang Obrolan</span>
      </a>
    </header>

    <div class="flex-1 px-gutter-xl py-gutter-xl flex flex-col gap-gutter-md overflow-y-auto">
      <div class="self-center px-gutter-md py-gutter-xs rounded-full bg-light-surface-container-lowest border border-light-outline-variant/50 text-label-md text-light-on-surface-variant shadow-sm">
        Pratinjau Pesan Terbaru
      </div>
      @foreach($recentMessages as $rm)
        @php $mine = $rm->sender_id === $user->id; @endphp
        <div class="max-w-lg rounded-lg px-gutter-lg py-gutter-md shadow-sm {{ $mine ? 'self-end bg-light-primary-container text-light-on-primary rounded-tr-sm' : 'self-start bg-light-surface-container-lowest dark:bg-dark-surface-container text-light-on-surface rounded-tl-sm border border-light-outline-variant/40' }}">
          @if(!$mine)
<div class="flex items-center gap-1.5 mb-1"><button type="button" data-user-info data-user-id="{{ $rm->sender->id }}" data-name="{{ $rm->sender->name }}" data-job="{{ $rm->sender->job_title }}" data-division="{{ $rm->sender->division }}" data-online="{{ $rm->sender->is_online ? '1' : '0' }}" data-last-seen="{{ $rm->sender->last_seen_at?->diffForHumans() }}" data-avatar="{{ $rm->sender->avatar_url }}" data-initials="{{ $rm->sender->initials }}" title="Info {{ $rm->sender->name }}" class="shrink-0 rounded-full cursor-pointer hover:opacity-80 transition-opacity">@include('partials.avatar', ['url' => $rm->sender->avatar_url, 'user_id' => $rm->sender->id, 'state' => $rm->sender->avatar_state, 'initials' => $rm->sender->initials, 'alt' => $rm->sender->name, 'class' => 'w-5 h-5 text-[9px]'])</button><form method="POST" action="{{ route('chat.start-private') }}">@csrf<input type="hidden" name="user_id" value="{{ $rm->sender->id }}"><button type="submit" data-private-user-id="{{ $rm->sender->id }}" title="Chat private dengan {{ $rm->sender->name }}" class="text-label-md text-light-primary text-left cursor-pointer hover:underline">{{ $rm->sender->name }}</button></form></div>
          @endif
          <p class="text-body-md">{{ $rm->body ?? $rm->attachment_name }}</p>
          <div class="flex justify-end mt-1 text-body-sm opacity-80">{{ $rm->created_at->format('H.i') }}</div>
        </div>
      @endforeach
    </div>
  </main>

  <!-- Right Panel: Info Grup & Anggota -->
  <section class="flex flex-col bg-light-surface-container-lowest dark:bg-dark-surface-container-low min-h-screen overflow-y-auto">
    <header class="px-gutter-lg py-gutter-md border-b border-light-outline-variant/60 flex items-center justify-between sticky top-0 bg-light-surface-container-lowest dark:bg-dark-surface-container-low z-10">
      <div class="flex items-center gap-gutter-md">
        <a href="{{ route('chat.show', $conversation) }}" aria-label="Tutup info grup" class="w-9 h-9 rounded-full text-light-on-surface-variant hover:bg-light-surface-container flex items-center justify-center">
          <span class="material-symbols-outlined text-[20px]">close</span>
        </a>
        <h1 class="font-headline text-headline-sm text-light-on-surface dark:text-dark-on-surface">Info grup</h1>
      </div>
      @if($isGroupAdmin)
        <button type="button" onclick="document.getElementById('edit-group-modal').removeAttribute('hidden')" aria-label="Edit grup" class="w-9 h-9 rounded-full text-light-on-surface-variant hover:bg-light-surface-container flex items-center justify-center cursor-pointer">
          <span class="material-symbols-outlined text-[20px]">edit</span>
        </button>
      @endif
    </header>

    <div class="flex-1 flex flex-col divide-y divide-light-surface-container dark:divide-dark-outline-variant/40">
      <div class="px-gutter-xl py-gutter-xl flex flex-col items-center text-center gap-gutter-sm">
@include('partials.avatar', ['url' => $conversation->displayAvatarUrlFor($user->id), 'initials' => $conversation->displayInitialsFor($user->id), 'alt' => $conversation->name, 'class' => 'w-24 h-24 text-display-lg shadow-sm', 'tone' => 'bg-light-primary-container text-light-on-primary'])
        <h2 class="font-headline text-headline-md text-light-on-surface dark:text-dark-on-surface mt-1">{{ $conversation->name }}</h2>
        <p class="text-body-md text-light-on-surface-variant">Grup • {{ $conversation->participants->count() }} anggota</p>
      </div>

      <div class="px-gutter-xl py-gutter-lg flex flex-col gap-1">
        <span class="text-label-md text-light-primary">Deskripsi grup</span>
        <p class="text-body-md text-light-on-surface dark:text-dark-on-surface text-pretty">{{ $conversation->description ?? 'Tidak ada deskripsi grup.' }}</p>
        <p class="text-body-sm text-light-on-surface-variant mt-1">Dibuat oleh {{ $conversation->creator->name }}, {{ $conversation->created_at->format('d M Y') }}</p>
      </div>

      <div class="px-gutter-xl py-gutter-lg flex items-center justify-between">
        <div class="flex items-center gap-gutter-md">
          <span class="material-symbols-outlined text-[20px] text-light-on-surface-variant">perm_media</span>
          <span class="text-body-md text-light-on-surface dark:text-dark-on-surface">Media, tautan, dan dokumen</span>
        </div>
        <span class="text-label-md text-light-primary tabular-nums">{{ $mediaMessages->count() }}</span>
      </div>

      <div class="px-gutter-xl py-gutter-md flex flex-col gap-gutter-md">
        <div class="flex items-center justify-between">
          <div class="flex items-center gap-gutter-md">
            <span class="material-symbols-outlined text-[20px] text-light-on-surface-variant">notifications_off</span>
            <span class="text-body-md text-light-on-surface dark:text-dark-on-surface">Bisukan notifikasi</span>
          </div>
          <form method="POST" action="{{ route('chat.mute', $conversation) }}">
            @csrf
            <button type="submit" class="px-gutter-md py-1 rounded-full text-label-md cursor-pointer {{ $participant->is_muted ? 'bg-light-primary text-light-on-primary' : 'bg-light-surface-container text-light-on-surface' }}">
              {{ $participant->is_muted ? 'Aktif (Dibisukan)' : 'Mati' }}
            </button>
          </form>
        </div>
        <div class="flex items-center justify-between">
          <div class="flex items-center gap-gutter-md">
            <span class="material-symbols-outlined text-[20px] text-light-on-surface-variant">timelapse</span>
            <div>
              <p class="text-body-md text-light-on-surface dark:text-dark-on-surface">Pesan sementara</p>
              <p class="text-body-sm text-light-on-surface-variant">{{ $conversation->disappearing_timer === 'off' ? 'Mati' : $conversation->disappearing_timer }}</p>
            </div>
          </div>
        </div>
        <div class="flex items-center justify-between">
          <div class="flex items-center gap-gutter-md">
            <span class="material-symbols-outlined text-[20px] text-light-on-surface-variant">lock</span>
            <div>
              <p class="text-body-md text-light-on-surface dark:text-dark-on-surface">Enkripsi</p>
              <p class="text-body-sm text-light-on-surface-variant">Pesan terenkripsi end-to-end</p>
            </div>
          </div>
        </div>
      </div>

      <!-- Anggota Grup -->
      <div class="px-gutter-xl py-gutter-lg flex flex-col gap-gutter-md">
        <div class="flex items-center justify-between">
          <span class="text-label-md text-light-on-surface-variant">{{ $conversation->participants->count() }} anggota</span>
        </div>

        @if($isGroupAdmin && $addableUsers->isNotEmpty())
          <form method="POST" action="{{ route('groups.members.add', $conversation) }}" class="flex items-center gap-gutter-sm">
            @csrf
            <select name="user_id" class="flex-1 px-gutter-md py-gutter-xs rounded-md bg-light-surface-container-low border border-light-outline-variant text-body-sm">
              @foreach($addableUsers as $au)
                <option value="{{ $au->id }}">{{ $au->name }} ({{ $au->division }})</option>
              @endforeach
            </select>
            <button type="submit" class="px-gutter-md py-gutter-xs rounded-full bg-light-primary text-light-on-primary text-label-md cursor-pointer">Tambah</button>
          </form>
        @endif

        @foreach($conversation->participants as $member)
          <div class="flex items-center justify-between py-1">
            <div class="flex items-center gap-gutter-md">
              <button type="button" data-user-info data-user-id="{{ $member->id }}" data-name="{{ $member->name }}" data-job="{{ $member->job_title }}" data-division="{{ $member->division }}" data-online="{{ $member->is_online ? '1' : '0' }}" data-last-seen="{{ $member->last_seen_at?->diffForHumans() }}" data-avatar="{{ $member->avatar_url }}" data-initials="{{ $member->initials }}" title="Info {{ $member->name }}" class="shrink-0 rounded-full cursor-pointer hover:opacity-80 transition-opacity">
@include('partials.avatar', ['url' => $member->avatar_url, 'user_id' => $member->id, 'state' => $member->avatar_state, 'initials' => $member->initials, 'alt' => $member->name, 'class' => 'w-9 h-9 text-label-md'])
              </button>
              <div>
                @if($member->id === $user->id)
                  <p class="text-body-md text-light-on-surface dark:text-dark-on-surface font-semibold">Anda ({{ $member->name }})</p>
                @else
                  <form method="POST" action="{{ route('chat.start-private') }}">
                    @csrf
                    <input type="hidden" name="user_id" value="{{ $member->id }}">
                    <button type="submit" data-private-user-id="{{ $member->id }}" title="Chat private dengan {{ $member->name }}"
                            class="text-body-md text-light-on-surface dark:text-dark-on-surface font-semibold text-left cursor-pointer hover:underline">{{ $member->name }}</button>
                  </form>
                @endif
                <p class="text-body-sm text-light-on-surface-variant">{{ $member->job_title ?? $member->division }}</p>
              </div>
            </div>
            <div class="flex items-center gap-1">
              @if($member->pivot->role === 'admin')
                <span class="px-gutter-sm py-0.5 rounded bg-light-secondary-container text-light-on-secondary-container text-label-sm">Admin Grup</span>
              @endif
              @if($isGroupAdmin && $member->id !== $user->id)
                <form method="POST" action="{{ route('groups.members.toggle-admin', [$conversation, $member]) }}">
                  @csrf
                  <button type="submit" title="Ubah Admin Grup" class="p-1 text-light-primary hover:bg-light-surface-container rounded cursor-pointer">
                    <span class="material-symbols-outlined text-[16px]">shield_person</span>
                  </button>
                </form>
                <form method="POST" action="{{ route('groups.members.remove', [$conversation, $member]) }}" onsubmit="return confirm('Keluarkan {{ $member->name }} dari grup?')">
                  @csrf @method('DELETE')
                  <button type="submit" title="Keluarkan" class="p-1 text-light-error hover:bg-light-error-container/30 rounded cursor-pointer">
                    <span class="material-symbols-outlined text-[16px]">person_remove</span>
                  </button>
                </form>
              @endif
            </div>
          </div>
        @endforeach
      </div>

      <!-- Danger Actions -->
      <div class="px-gutter-xl py-gutter-lg flex flex-col gap-gutter-md">
        <form method="POST" action="{{ route('groups.leave', $conversation) }}" onsubmit="return confirm('Yakin ingin keluar dari grup ini?')">
          @csrf
          <button type="submit" class="flex items-center gap-gutter-md text-light-error hover:underline cursor-pointer">
            <span class="material-symbols-outlined text-[20px]">logout</span>
            <span class="text-label-lg">Keluar dari grup</span>
          </button>
        </form>
        <form method="POST" action="{{ route('groups.report', $conversation) }}">
          @csrf
          <button type="submit" class="flex items-center gap-gutter-md text-light-error hover:underline cursor-pointer">
            <span class="material-symbols-outlined text-[20px]">thumb_down</span>
            <span class="text-label-lg">Laporkan grup</span>
          </button>
        </form>
      </div>
    </div>
  </section>
</div>

@if($isGroupAdmin)
<div id="edit-group-modal" hidden class="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-gutter-lg">
  <form method="POST" action="{{ route('groups.update', $conversation) }}" class="w-full max-w-md bg-light-surface-container-lowest dark:bg-dark-surface-container rounded-xl border border-light-outline-variant shadow-xl p-gutter-xl flex flex-col gap-gutter-md">
    @csrf @method('PUT')
    <div class="flex items-center justify-between">
      <h2 class="font-headline text-headline-sm">Edit Informasi Grup</h2>
      <button type="button" onclick="document.getElementById('edit-group-modal').setAttribute('hidden','')" class="cursor-pointer">
        <span class="material-symbols-outlined text-[20px]">close</span>
      </button>
    </div>
    <label class="flex flex-col gap-1">
      <span class="text-label-md">Nama Grup</span>
      <input type="text" name="name" value="{{ $conversation->name }}" required class="px-3 py-2 rounded-md border border-light-outline-variant">
    </label>
    <label class="flex flex-col gap-1">
      <span class="text-label-md">Deskripsi</span>
      <textarea name="description" rows="3" class="px-3 py-2 rounded-md border border-light-outline-variant">{{ $conversation->description }}</textarea>
    </label>
    <label class="flex items-center justify-between">
      <span class="text-body-md">Semua anggota boleh mengirim pesan</span>
      <input type="checkbox" name="members_can_send" value="1" @checked($conversation->members_can_send)>
    </label>
    <button type="submit" class="px-gutter-xl py-gutter-sm rounded-full bg-light-primary text-light-on-primary text-label-lg cursor-pointer">Simpan Perubahan</button>
  </form>
</div>
@endif

<!-- Modal: Info Anggota Grup (klik avatar) -->
<div id="user-info-modal" hidden class="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-gutter-lg">
  <div class="w-full max-w-sm bg-light-surface-container-lowest dark:bg-dark-surface-container rounded-xl border border-light-outline-variant shadow-xl p-gutter-xl flex flex-col items-center gap-gutter-md text-center">
    <div id="user-info-avatar" class="w-24 h-24 rounded-full bg-light-secondary-container text-light-on-secondary-container flex items-center justify-center overflow-hidden relative">
      <span id="user-info-initials" class="font-headline text-display-lg"></span>
      <img id="user-info-img" alt="" class="absolute inset-0 w-full h-full object-cover" hidden>
    </div>
    <div>
      <h2 id="user-info-name" class="font-headline text-headline-sm text-light-on-surface dark:text-dark-on-surface"></h2>
      <p id="user-info-role" class="text-body-md text-light-on-surface-variant"></p>
      <p id="user-info-status" class="text-body-sm"></p>
    </div>
    <div class="flex items-center gap-gutter-sm w-full">
      <button type="button" onclick="document.getElementById('user-info-modal').setAttribute('hidden','')"
              class="flex-1 px-gutter-lg py-gutter-sm rounded-full bg-light-surface-container text-light-on-surface text-label-lg cursor-pointer hover:bg-light-surface-variant">Tutup</button>
      <form method="POST" action="{{ route('chat.start-private') }}" class="flex-1">
        @csrf
        <input type="hidden" name="user_id" id="user-info-user-id" value="">
        <button type="submit" id="user-info-chat-btn"
                class="w-full px-gutter-lg py-gutter-sm rounded-full bg-light-primary text-light-on-primary text-label-lg cursor-pointer hover:opacity-90">
          <span class="material-symbols-outlined text-[18px] align-middle">chat</span> Chat
        </button>
      </form>
    </div>
  </div>
</div>
<script>
  document.querySelectorAll('[data-user-info]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const d = btn.dataset;
      document.getElementById('user-info-name').textContent = d.name || '';
      document.getElementById('user-info-role').textContent = [d.job, d.division].filter(Boolean).join(' • ');
      const statusEl = document.getElementById('user-info-status');
      const online = d.online === '1';
      statusEl.textContent = online ? 'online' : ('terakhir dilihat ' + (d.lastSeen || 'baru saja'));
      statusEl.className = 'text-body-sm ' + (online ? 'text-success font-semibold' : 'text-light-on-surface-variant');
      document.getElementById('user-info-initials').textContent = d.initials || '';
      const img = document.getElementById('user-info-img');
      if (d.avatar) { img.src = d.avatar; img.removeAttribute('hidden'); } else { img.setAttribute('hidden', ''); }
      document.getElementById('user-info-user-id').value = d.userId || '';
      document.getElementById('user-info-chat-btn').closest('form').style.display =
        Number(d.userId) === {{ $user->id }} ? 'none' : '';
      document.getElementById('user-info-modal').removeAttribute('hidden');
    });
  });
  document.getElementById('user-info-modal')?.addEventListener('click', (e) => {
    if (e.target.id === 'user-info-modal') e.target.setAttribute('hidden', '');
  });
</script>
@endsection
