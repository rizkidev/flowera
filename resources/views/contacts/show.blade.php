@extends('layouts.app')
@section('title', "FlowEra — Info Kontak {$contact->name}")

@section('content')
<div class="min-h-screen w-full grid grid-cols-1 lg:grid-cols-[64px_1fr_380px] bg-light-surface-container-lowest dark:bg-dark-surface">
  @include('partials.nav-rail', ['hideMobileBottomNav' => true])

  <!-- Center Pane: Private Chat Preview (Desktop) -->
  <main class="hidden lg:flex flex-col bg-light-surface-container-low dark:bg-dark-surface border-r border-light-outline-variant/60 min-h-screen">
    <header class="px-gutter-xl py-gutter-md bg-light-surface-container-lowest dark:bg-dark-surface-container-low border-b border-light-outline-variant/60 flex items-center justify-between">
      <div class="flex items-center gap-gutter-md">
@include('partials.avatar', ['url' => $contact->avatar_url, 'user_id' => $contact->id, 'state' => $contact->avatar_state, 'initials' => $contact->initials, 'alt' => $contact->name, 'class' => 'w-10 h-10 text-title-md'])
        <div>
          <h2 class="text-title-md text-light-on-surface dark:text-dark-on-surface">{{ $contact->name }}</h2>
          <p class="text-body-sm {{ $contact->is_online ? 'text-success font-semibold' : 'text-light-on-surface-variant' }}">
            {{ $contact->is_online ? 'online' : 'terakhir dilihat ' . ($contact->last_seen_at?->diffForHumans() ?? 'baru saja') }}
          </p>
        </div>
      </div>
      <form method="POST" action="{{ route('chat.start-private') }}">
        @csrf
        <input type="hidden" name="user_id" value="{{ $contact->id }}">
        <button type="submit" class="inline-flex items-center gap-gutter-xs px-gutter-md py-gutter-xs rounded-full bg-light-primary text-light-on-primary text-label-md hover:bg-light-primary-container cursor-pointer">
          <span class="material-symbols-outlined text-[16px]">chat</span>
          <span>Buka Obrolan</span>
        </button>
      </form>
    </header>

    <div class="flex-1 px-gutter-xl py-gutter-xl flex flex-col gap-gutter-md overflow-y-auto">
      @foreach($recentMessages as $rm)
        @php $mine = $rm->sender_id === $currentUser->id; @endphp
        <div class="max-w-lg rounded-lg px-gutter-lg py-gutter-md shadow-sm {{ $mine ? 'self-end bg-light-primary-container text-light-on-primary' : 'self-start bg-light-surface-container-lowest dark:bg-dark-surface-container border border-light-outline-variant/40' }}">
          <p class="text-body-md">{{ $rm->body ?? $rm->attachment_name }}</p>
          <div class="flex justify-end mt-1 text-body-sm opacity-80">{{ $rm->created_at->format('H.i') }}</div>
        </div>
      @endforeach
    </div>
  </main>

  <!-- Right Panel: Info Kontak -->
  <section class="flex flex-col bg-light-surface-container-lowest dark:bg-dark-surface-container-low min-h-screen">
    <header class="px-gutter-lg py-gutter-md border-b border-light-outline-variant/60 flex items-center gap-gutter-md">
      <a href="{{ $privateConversation ? route('chat.show', $privateConversation) : route('chat.index') }}" aria-label="Tutup info kontak" class="w-9 h-9 rounded-full text-light-on-surface-variant hover:bg-light-surface-container flex items-center justify-center">
        <span class="material-symbols-outlined text-[20px]">close</span>
      </a>
      <h1 class="font-headline text-headline-sm text-light-on-surface dark:text-dark-on-surface">Info kontak</h1>
    </header>

    <div class="flex-1 flex flex-col divide-y divide-light-surface-container dark:divide-dark-outline-variant/40">
      <div class="px-gutter-xl py-gutter-xl flex flex-col items-center text-center gap-gutter-xs">
@include('partials.avatar', ['url' => $contact->avatar_url, 'user_id' => $contact->id, 'state' => $contact->avatar_state, 'initials' => $contact->initials, 'alt' => $contact->name, 'class' => 'w-24 h-24 text-display-lg shadow-sm'])
        <h2 class="font-headline text-headline-md text-light-on-surface dark:text-dark-on-surface mt-gutter-sm">{{ $contact->name }}</h2>
        <p class="text-body-md text-light-on-surface-variant">{{ $contact->email }}</p>
        <span class="px-gutter-md py-0.5 rounded-full {{ $contact->is_online ? 'bg-success-container text-on-success-container' : 'bg-light-surface-container text-light-on-surface-variant' }} text-label-md mt-1">
          {{ $contact->is_online ? 'Online' : 'Offline' }} • {{ $contact->division }}
        </span>
      </div>

      <div class="px-gutter-xl py-gutter-lg flex flex-col gap-1">
        <span class="text-label-md text-light-primary">Info</span>
        <p class="text-body-md text-light-on-surface dark:text-dark-on-surface text-pretty">{{ $contact->bio ?? ($contact->job_title ?? 'Anggota tim FlowEra') }}</p>
      </div>

      @if($privateConversation && $participant)
      <div class="px-gutter-xl py-gutter-lg flex items-center justify-between">
        <div class="flex items-center gap-gutter-md">
          <span class="material-symbols-outlined text-[20px] text-light-on-surface-variant">notifications_off</span>
          <span class="text-body-md text-light-on-surface dark:text-dark-on-surface">Bisukan notifikasi</span>
        </div>
        <form method="POST" action="{{ route('chat.mute', $privateConversation) }}">
          @csrf
          <button type="submit" class="px-gutter-md py-1 rounded-full text-label-md cursor-pointer {{ $participant->is_muted ? 'bg-light-primary text-light-on-primary' : 'bg-light-surface-container text-light-on-surface' }}">
            {{ $participant->is_muted ? 'Dibisukan' : 'Aktif' }}
          </button>
        </form>
      </div>
      @endif

      <div class="px-gutter-xl py-gutter-lg flex flex-col gap-gutter-md">
        <span class="text-label-md text-light-on-surface-variant">{{ $sharedGroups->count() }} grup yang sama</span>
        @forelse($sharedGroups as $sg)
          <a href="{{ route('groups.show', $sg) }}" class="flex items-center gap-gutter-md hover:bg-light-surface-container-low rounded-lg p-1">
@include('partials.avatar', ['url' => $sg->displayAvatarUrlFor($currentUser->id), 'user_id' => $sg->displayAvatarUserIdFor($currentUser->id), 'state' => $sg->displayAvatarStateFor($currentUser->id), 'initials' => $sg->displayInitialsFor($currentUser->id), 'alt' => $sg->name, 'class' => 'w-10 h-10 text-label-lg', 'tone' => 'bg-light-primary-container text-light-on-primary'])
            <div>
              <p class="text-body-md text-light-on-surface dark:text-dark-on-surface font-semibold">{{ $sg->name }}</p>
              <p class="text-body-sm text-light-on-surface-variant">{{ $sg->participants->count() }} anggota</p>
            </div>
          </a>
        @empty
          <p class="text-body-sm text-light-on-surface-variant">Tidak ada grup yang sama.</p>
        @endforelse
      </div>

      @if($contact->id !== $currentUser->id)
      <div class="px-gutter-xl py-gutter-lg flex flex-col gap-gutter-md">
        <form method="POST" action="{{ route('contacts.block', $contact) }}">
          @csrf
          <button type="submit" class="flex items-center gap-gutter-md text-light-error hover:underline cursor-pointer">
            <span class="material-symbols-outlined text-[20px]">block</span>
            <span class="text-label-lg">{{ $isBlocked ? 'Buka blokir ' . $contact->name : 'Blokir ' . $contact->name }}</span>
          </button>
        </form>
        <form method="POST" action="{{ route('contacts.report', $contact) }}">
          @csrf
          <button type="submit" class="flex items-center gap-gutter-md text-light-error hover:underline cursor-pointer">
            <span class="material-symbols-outlined text-[20px]">thumb_down</span>
            <span class="text-label-lg">Laporkan kontak</span>
          </button>
        </form>
      </div>
      @endif
    </div>
  </section>
</div>
@endsection
