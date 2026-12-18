@extends('layouts.app')
@section('title', 'FlowEra — Pengaturan')

@section('content')
@php
    $menus = [
        ['key' => 'akun', 'icon' => 'key', 'title' => 'Akun', 'desc' => 'Notifikasi keamanan, verifikasi dua langkah'],
        ['key' => 'privasi', 'icon' => 'lock', 'title' => 'Privasi', 'desc' => 'Terakhir dilihat, blokir kontak, pesan sementara'],
        ['key' => 'chat', 'icon' => 'chat', 'title' => 'Chat', 'desc' => 'Tema tampilan, enter untuk kirim, cadangan'],
        ['key' => 'notifikasi', 'icon' => 'notifications', 'title' => 'Notifikasi & PWA', 'desc' => 'Pop-up pesan, suara, aplikasi desktop'],
        ['key' => 'perangkat', 'icon' => 'devices', 'title' => 'Perangkat Tertaut', 'desc' => $linkedDevices->count() . ' perangkat aktif'],
        ['key' => 'profil', 'icon' => 'face', 'title' => 'Avatar & Profil', 'desc' => 'Ubah foto profil, nama tampilan, bio'],
        ['key' => 'penyimpanan', 'icon' => 'data_usage', 'title' => 'Penyimpanan dan Data', 'desc' => 'Penggunaan jaringan, unduh otomatis'],
        ['key' => 'bahasa', 'icon' => 'language', 'title' => 'Bahasa Aplikasi', 'desc' => $settings->language === 'en' ? 'English (US)' : 'Bahasa Indonesia'],
        ['key' => 'bantuan', 'icon' => 'help', 'title' => 'Bantuan & Pintasan', 'desc' => 'Pusat bantuan, pintasan keyboard, Admin IT'],
    ];
    $storageMb = number_format($totalStorageBytes / 1048576, 2);
@endphp

<div class="min-h-screen w-full grid grid-cols-1 lg:grid-cols-[64px_360px_1fr] bg-light-surface-container-lowest dark:bg-dark-surface pb-16 lg:pb-0">
  @include('partials.nav-rail')

  <!-- Left Settings Menu List -->
  <section class="{{ $hasExplicitTab ? 'hidden lg:flex' : 'flex' }} flex-col border-r border-light-outline-variant/60 dark:border-dark-outline-variant/60 bg-light-surface-container-lowest dark:bg-dark-surface-container-low">
    <header class="px-gutter-lg pt-gutter-lg pb-gutter-md flex items-center justify-between">
      <h1 class="font-headline text-headline-md text-light-on-surface dark:text-dark-on-surface">Pengaturan</h1>
      <a href="{{ route('chat.index') }}" class="lg:hidden text-label-md text-light-primary">Kembali ke Chat</a>
    </header>

    <div class="px-gutter-lg mb-gutter-md">
      <div class="relative flex items-center">
        <span aria-hidden="true" class="material-symbols-outlined text-[20px] text-light-on-surface-variant absolute left-gutter-lg pointer-events-none">search</span>
        <input id="settings-search" type="search" placeholder="Cari pengaturan"
               class="w-full pl-11 pr-gutter-lg py-gutter-sm rounded-full bg-light-surface-container-low dark:bg-dark-surface-container border border-transparent text-body-md text-light-on-surface dark:text-dark-on-surface outline-none focus:border-light-primary">
      </div>
    </div>

    <a href="{{ route('settings.index', 'profil') }}"
       class="mx-gutter-md mb-gutter-sm p-gutter-md rounded-lg bg-light-surface-container-low dark:bg-dark-surface-container flex items-center gap-gutter-md text-left hover:bg-light-surface-container transition-colors">
      <div class="w-14 h-14 rounded-full bg-light-primary text-light-on-primary flex items-center justify-center font-headline text-headline-sm shrink-0 overflow-hidden relative">
        {{ $user->initials }}
        @if($user->avatar_url)
          <img data-user-avatar-id="{{ $user->id }}" data-avatar-state="{{ $user->avatar_state }}" src="{{ $user->avatar_url }}" alt="{{ $user->name }}" class="absolute inset-0 w-full h-full object-cover" onerror="this.remove()">
        @endif
      </div>
      <div class="min-w-0 flex-1">
        <p class="text-title-md text-light-on-surface dark:text-dark-on-surface truncate">{{ $user->name }}</p>
        <p class="text-body-sm text-light-on-surface-variant truncate">{{ $user->job_title ?? $user->division }} • {{ $user->email }}</p>
      </div>
      <span class="material-symbols-outlined text-[20px] text-light-primary">qr_code_2</span>
    </a>

    <nav aria-label="Menu pengaturan" class="flex-1 px-gutter-md py-gutter-xs flex flex-col gap-0.5 overflow-y-auto">
      @foreach($menus as $m)
        @php $isCur = $activeTab === $m['key']; @endphp
        <a href="{{ route('settings.index', $m['key']) }}" data-setting-item="{{ mb_strtolower($m['title'] . ' ' . $m['desc']) }}"
           class="setting-nav-item w-full px-gutter-md py-gutter-md rounded-lg flex items-center gap-gutter-lg text-left transition-colors {{ $isCur ? 'bg-light-secondary-container/60 dark:bg-dark-secondary-container/50' : 'hover:bg-light-surface-container-low dark:hover:bg-dark-surface-container' }}">
          <span class="material-symbols-outlined text-[22px] {{ $isCur ? 'text-light-primary dark:text-dark-primary' : 'text-light-on-surface-variant' }}">{{ $m['icon'] }}</span>
          <div>
            <p class="text-body-md font-semibold {{ $isCur ? 'text-light-primary dark:text-dark-primary' : 'text-light-on-surface dark:text-dark-on-surface' }}">{{ $m['title'] }}</p>
            <p class="text-body-sm text-light-on-surface-variant">{{ $m['desc'] }}</p>
          </div>
        </a>
      @endforeach

      <div class="my-gutter-xs border-t border-light-outline-variant/40"></div>

      <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="w-full px-gutter-md py-gutter-md rounded-lg hover:bg-light-error-container/30 flex items-center gap-gutter-lg text-left transition-colors cursor-pointer">
          <span class="material-symbols-outlined text-[22px] text-light-error">logout</span>
          <span class="text-body-md text-light-error font-semibold">Keluar</span>
        </button>
      </form>
    </nav>
  </section>

  <!-- Right Settings Detail Workspace -->
  <main class="{{ $hasExplicitTab ? 'flex' : 'hidden lg:flex' }} flex-col bg-light-surface-container-low dark:bg-dark-surface px-gutter-lg lg:px-gutter-xl py-gutter-xl">
    <div class="max-w-2xl w-full mx-auto flex flex-col gap-gutter-xl">
      <div class="lg:hidden">
        <a href="{{ route('settings.index') }}" class="inline-flex items-center gap-1 text-label-md text-light-primary">
          <span class="material-symbols-outlined text-[18px]">arrow_back</span>
          <span>Kembali ke Menu Pengaturan</span>
        </a>
      </div>

      @if($activeTab === 'profil')
        <section class="bg-light-surface-container-lowest dark:bg-dark-surface-container rounded-xl border border-light-outline-variant/60 p-gutter-xl flex flex-col gap-gutter-lg">
          <div class="flex items-center justify-between">
            <div>
              <h2 class="font-headline text-headline-md text-light-on-surface dark:text-dark-on-surface">Profil &amp; Akun Saya</h2>
              <p class="text-body-sm text-light-on-surface-variant">Atur informasi profil yang terlihat oleh rekan tim di FlowEra.</p>
            </div>
            <span class="px-gutter-md py-1 rounded-full bg-success-container text-on-success-container text-label-md">Online</span>
          </div>

          <form method="POST" action="{{ route('settings.profile') }}" enctype="multipart/form-data" class="flex flex-col gap-gutter-lg">
            @csrf
            <div class="flex items-center gap-gutter-lg">
              <div class="w-20 h-20 rounded-full bg-light-primary text-light-on-primary flex items-center justify-center font-headline text-headline-lg shrink-0 overflow-hidden relative">
                {{ $user->initials }}
                @if($user->avatar_url)
                  <img data-user-avatar-id="{{ $user->id }}" data-avatar-state="{{ $user->avatar_state }}" src="{{ $user->avatar_url }}" alt="{{ $user->name }}" class="absolute inset-0 w-full h-full object-cover" onerror="this.remove()">
                @endif
              </div>
              <div class="flex flex-col gap-gutter-xs">
                <label class="inline-flex items-center gap-gutter-xs px-gutter-lg py-gutter-sm rounded-full bg-light-secondary-container text-light-on-secondary-container text-label-md hover:bg-light-surface-variant cursor-pointer w-fit">
                  <span class="material-symbols-outlined text-[18px]">photo_camera</span>
                  <span>Ubah foto profil</span>
                  <input type="file" name="avatar" accept="image/png,image/jpeg,image/webp,image/gif" class="hidden">
                </label>
                <p class="text-body-sm text-light-on-surface-variant">Format PNG, JPG, WebP, atau GIF (animasi tetap bergerak), maksimal 2 MB</p>
                <p class="text-body-sm text-light-on-surface-variant">Animasi avatar: <span data-avatar-state-label>{{ $user->avatar_state_label }}</span> (diam, bekerja, membuat sesuatu, bangun, merayakan — berganti mengikuti keadaan)</p>
              </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-gutter-md">
              <label class="flex flex-col gap-gutter-xs">
                <span class="font-body text-label-md text-light-on-surface dark:text-dark-on-surface">Nama lengkap</span>
                <input type="text" name="name" value="{{ old('name', $user->name) }}" required class="w-full px-gutter-lg py-gutter-md rounded-md bg-light-surface-container-lowest dark:bg-dark-surface border border-light-outline-variant text-body-md outline-none focus:border-light-primary">
              </label>

              <label class="flex flex-col gap-gutter-xs">
                <span class="font-body text-label-md text-light-on-surface dark:text-dark-on-surface">Jabatan</span>
                <input type="text" name="job_title" value="{{ old('job_title', $user->job_title) }}" class="w-full px-gutter-lg py-gutter-md rounded-md bg-light-surface-container-lowest dark:bg-dark-surface border border-light-outline-variant text-body-md outline-none focus:border-light-primary">
              </label>
            </div>

            <label class="flex flex-col gap-gutter-xs">
              <span class="font-body text-label-md text-light-on-surface dark:text-dark-on-surface">Email kantor</span>
              <input type="email" value="{{ $user->email }}" readonly class="w-full px-gutter-lg py-gutter-md rounded-md bg-light-surface-container-low dark:bg-dark-surface border border-light-outline-variant text-body-md text-light-on-surface-variant outline-none">
            </label>

            <label class="flex flex-col gap-gutter-xs">
              <span class="font-body text-label-md text-light-on-surface dark:text-dark-on-surface">Info / Bio</span>
              <input type="text" name="bio" value="{{ old('bio', $user->bio) }}" class="w-full px-gutter-lg py-gutter-md rounded-md bg-light-surface-container-lowest dark:bg-dark-surface border border-light-outline-variant text-body-md outline-none focus:border-light-primary">
            </label>

            <div class="flex justify-end">
              <button type="submit" class="inline-flex items-center justify-center px-gutter-xl py-gutter-md rounded-full bg-light-primary text-light-on-primary hover:bg-light-primary-container transition-colors cursor-pointer">
                <span class="font-body text-label-lg">Simpan profil</span>
              </button>
            </div>
          </form>
        </section>

      @elseif($activeTab === 'akun')
        <section class="bg-light-surface-container-lowest dark:bg-dark-surface-container rounded-xl border border-light-outline-variant/60 p-gutter-xl flex flex-col gap-gutter-md">
          <h2 class="font-headline text-headline-md text-light-on-surface dark:text-dark-on-surface">Akun &amp; Keamanan</h2>
          <form method="POST" action="{{ route('settings.account') }}" class="divide-y divide-light-outline-variant/40 flex flex-col">
            @csrf
            <div class="py-gutter-md flex items-center justify-between gap-gutter-md">
              <div>
                <p class="text-body-md font-semibold">Notifikasi keamanan</p>
                <p class="text-body-sm text-light-on-surface-variant">Beri tahu saat kode enkripsi obrolan berubah.</p>
              </div>
              <input type="checkbox" name="security_notifications" value="1" @checked($settings->security_notifications) class="w-5 h-5 rounded border-light-outline-variant text-light-primary">
            </div>
            <div class="py-gutter-md flex flex-col gap-gutter-sm">
              <div class="flex items-center justify-between gap-gutter-md">
                <div>
                  <p class="text-body-md font-semibold">Verifikasi dua langkah (2FA)</p>
                  <p class="text-body-sm text-light-on-surface-variant">Aktifkan PIN 6 digit &amp; email pemulihan</p>
                </div>
                <input type="checkbox" name="two_factor_enabled" value="1" @checked($settings->two_factor_enabled) class="w-5 h-5 rounded border-light-outline-variant text-light-primary">
              </div>
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-gutter-sm mt-1">
                <input type="text" name="two_factor_pin" maxlength="6" placeholder="PIN 6 digit baru (opsional)" class="px-3 py-2 rounded-md border border-light-outline-variant text-body-sm">
                <input type="email" name="recovery_email" value="{{ $settings->recovery_email }}" placeholder="Email pemulihan" class="px-3 py-2 rounded-md border border-light-outline-variant text-body-sm">
              </div>
            </div>
            <div class="py-gutter-md flex flex-col gap-gutter-xs">
              <span class="text-body-md font-semibold">Ubah email kantor</span>
              <input type="email" name="email" value="{{ $user->email }}" class="px-3 py-2 rounded-md border border-light-outline-variant text-body-sm">
            </div>
            <div class="py-gutter-md flex items-center justify-between gap-gutter-md">
              <div>
                <p class="text-body-md font-semibold">Minta info akun</p>
                <p class="text-body-sm text-light-on-surface-variant">Unduh laporan aktivitas dan pengaturan akun Anda (JSON).</p>
              </div>
              <a href="{{ route('settings.account.download') }}" class="px-gutter-md py-gutter-xs rounded-full bg-light-surface-container text-light-primary text-label-md hover:bg-light-surface-container-high">Unduh laporan</a>
            </div>
            <div class="pt-gutter-md flex justify-end">
              <button type="submit" class="px-gutter-xl py-gutter-sm rounded-full bg-light-primary text-light-on-primary text-label-lg cursor-pointer">Simpan Pengaturan Akun</button>
            </div>
          </form>
        </section>

        <section class="bg-light-surface-container-lowest dark:bg-dark-surface-container rounded-xl border border-light-outline-variant/60 p-gutter-xl flex flex-col gap-gutter-md">
          <h2 class="font-headline text-headline-md text-light-on-surface dark:text-dark-on-surface">Ubah Kata Sandi</h2>
          <form method="POST" action="{{ route('settings.password') }}" class="flex flex-col gap-gutter-md">
            @csrf
            <label class="flex flex-col gap-gutter-xs">
              <span class="font-body text-label-md">Kata sandi saat ini</span>
              <input type="password" name="current_password" required autocomplete="current-password" placeholder="Masukkan kata sandi saat ini"
                     class="w-full px-gutter-lg py-gutter-md rounded-md bg-light-surface-container-lowest dark:bg-dark-surface border border-light-outline-variant text-body-md outline-none focus:border-light-primary">
            </label>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-gutter-md">
              <label class="flex flex-col gap-gutter-xs">
                <span class="font-body text-label-md">Kata sandi baru</span>
                <input type="password" name="password" required minlength="8" autocomplete="new-password" placeholder="Minimal 8 karakter"
                       class="w-full px-gutter-lg py-gutter-md rounded-md bg-light-surface-container-lowest dark:bg-dark-surface border border-light-outline-variant text-body-md outline-none focus:border-light-primary">
              </label>
              <label class="flex flex-col gap-gutter-xs">
                <span class="font-body text-label-md">Konfirmasi kata sandi baru</span>
                <input type="password" name="password_confirmation" required minlength="8" autocomplete="new-password" placeholder="Ulangi kata sandi baru"
                       class="w-full px-gutter-lg py-gutter-md rounded-md bg-light-surface-container-lowest dark:bg-dark-surface border border-light-outline-variant text-body-md outline-none focus:border-light-primary">
              </label>
            </div>
            <div class="flex justify-end">
              <button type="submit" class="px-gutter-xl py-gutter-sm rounded-full bg-light-primary text-light-on-primary text-label-lg cursor-pointer">Perbarui Kata Sandi</button>
            </div>
          </form>
        </section>

      @elseif($activeTab === 'privasi')
        <section class="bg-light-surface-container-lowest dark:bg-dark-surface-container rounded-xl border border-light-outline-variant/60 p-gutter-xl flex flex-col gap-gutter-md">
          <h2 class="font-headline text-headline-md">Privasi</h2>
          <form method="POST" action="{{ route('settings.privacy') }}" class="divide-y divide-light-outline-variant/40 flex flex-col">
            @csrf
            <div class="py-gutter-md flex items-center justify-between gap-gutter-md">
              <div>
                <p class="text-body-md font-semibold">Terakhir dilihat &amp; online</p>
                <p class="text-body-sm text-light-on-surface-variant">Siapa yang dapat melihat status online Anda</p>
              </div>
              <select name="last_seen_visibility" class="px-gutter-md py-gutter-xs rounded-md bg-light-surface-container-low border border-light-outline-variant text-body-sm">
                <option value="all" @selected($settings->last_seen_visibility === 'all')>Semua rekan tim</option>
                <option value="division" @selected($settings->last_seen_visibility === 'division')>Divisi saya saja</option>
                <option value="nobody" @selected($settings->last_seen_visibility === 'nobody')>Tidak ada</option>
              </select>
            </div>
            <div class="py-gutter-md flex items-center justify-between gap-gutter-md">
              <div>
                <p class="text-body-md font-semibold">Laporan dibaca (centang biru)</p>
                <p class="text-body-sm text-light-on-surface-variant">Tampilkan status pesan sudah dibaca di obrolan pribadi.</p>
              </div>
              <input type="checkbox" name="read_receipts" value="1" @checked($settings->read_receipts) class="w-5 h-5 rounded border-light-outline-variant text-light-primary">
            </div>
            <div class="py-gutter-md flex items-center justify-between gap-gutter-md">
              <div>
                <p class="text-body-md font-semibold">Timer pesan sementara default</p>
                <p class="text-body-sm text-light-on-surface-variant">Terapkan pada chat baru</p>
              </div>
              <select name="default_disappearing_timer" class="px-gutter-md py-gutter-xs rounded-md bg-light-surface-container-low border border-light-outline-variant text-body-sm">
                <option value="off" @selected($settings->default_disappearing_timer === 'off')>Mati</option>
                <option value="24h" @selected($settings->default_disappearing_timer === '24h')>24 jam</option>
                <option value="7d" @selected($settings->default_disappearing_timer === '7d')>7 hari</option>
                <option value="90d" @selected($settings->default_disappearing_timer === '90d')>90 hari</option>
              </select>
            </div>
            <div class="pt-gutter-md flex justify-end">
              <button type="submit" class="px-gutter-xl py-gutter-sm rounded-full bg-light-primary text-light-on-primary text-label-lg cursor-pointer">Simpan Privasi</button>
            </div>
          </form>

          <div class="pt-gutter-md border-t border-light-outline-variant/40">
            <h3 class="text-label-lg text-light-on-surface mb-2">Kontak diblokir ({{ $blockedUsers->count() }})</h3>
            @forelse($blockedUsers as $bu)
              <div class="flex items-center justify-between py-2">
                <span class="text-body-md">{{ $bu->blockedUser->name }} ({{ $bu->blockedUser->email }})</span>
                <form method="POST" action="{{ route('contacts.block', $bu->blocked_user_id) }}">
                  @csrf
                  <button type="submit" class="text-label-md text-light-primary hover:underline cursor-pointer">Buka Blokir</button>
                </form>
              </div>
            @empty
              <p class="text-body-sm text-light-on-surface-variant">Tidak ada kontak yang diblokir.</p>
            @endforelse
          </div>
        </section>

      @elseif($activeTab === 'chat')
        <section class="bg-light-surface-container-lowest dark:bg-dark-surface-container rounded-xl border border-light-outline-variant/60 p-gutter-xl flex flex-col gap-gutter-md">
          <h2 class="font-headline text-headline-md">Chat &amp; Tampilan</h2>
          <form method="POST" action="{{ route('settings.chat') }}" class="divide-y divide-light-outline-variant/40 flex flex-col">
            @csrf
            <div class="py-gutter-md flex items-center justify-between">
              <div>
                <p class="text-body-md font-semibold">Tema tampilan</p>
                <p class="text-body-sm text-light-on-surface-variant">Pilih mode terang biru atau gelap</p>
              </div>
              <select name="theme" class="px-gutter-md py-gutter-xs rounded-md bg-light-surface-container-low border border-light-outline-variant text-body-sm">
                <option value="light_blue" @selected($settings->theme === 'light_blue')>Terang Biru</option>
                <option value="dark" @selected($settings->theme === 'dark')>Mode Gelap</option>
              </select>
            </div>
            <div class="py-gutter-md flex items-center justify-between">
              <div>
                <p class="text-body-md font-semibold">Enter untuk mengirim pesan</p>
                <p class="text-body-sm text-light-on-surface-variant">Tekan tombol Enter untuk langsung mengirim chat</p>
              </div>
              <input type="checkbox" name="enter_to_send" value="1" @checked($settings->enter_to_send) class="w-5 h-5 rounded border-light-outline-variant text-light-primary">
            </div>
            <div class="py-gutter-md flex items-center justify-between">
              <div>
                <p class="text-body-md font-semibold">Cadangan chat perusahaan</p>
                <p class="text-body-sm text-light-on-surface-variant">Terakhir dicadangkan: {{ $settings->last_backup_at?->format('d M Y, H.i') ?? 'Belum pernah' }}</p>
              </div>
              <button type="submit" name="action" value="backup" class="px-gutter-md py-gutter-xs rounded-full bg-light-secondary-container text-light-on-secondary-container text-label-md cursor-pointer">Cadangkan Sekarang</button>
            </div>
            <div class="pt-gutter-md flex justify-end">
              <button type="submit" class="px-gutter-xl py-gutter-sm rounded-full bg-light-primary text-light-on-primary text-label-lg cursor-pointer">Simpan Pengaturan Chat</button>
            </div>
          </form>
        </section>

      @elseif($activeTab === 'notifikasi')
        <section class="bg-light-surface-container-lowest dark:bg-dark-surface-container rounded-xl border border-light-outline-variant/60 p-gutter-xl flex flex-col gap-gutter-md">
          <h2 class="font-headline text-headline-md">Notifikasi &amp; PWA</h2>
          <form method="POST" action="{{ route('settings.notifications') }}" class="divide-y divide-light-outline-variant/40 flex flex-col">
            @csrf
            <div class="py-gutter-md flex items-center justify-between">
              <div>
                <p class="text-body-md font-semibold">Pop-up notifikasi pesan masuk</p>
                <p class="text-body-sm text-light-on-surface-variant">Tampilkan notifikasi melayang di PC dan mobile</p>
              </div>
              <input type="checkbox" name="popup_notifications" value="1" @checked($settings->popup_notifications) class="w-5 h-5 rounded border-light-outline-variant text-light-primary">
            </div>
            <div class="py-gutter-md flex items-center justify-between">
              <div>
                <p class="text-body-md font-semibold">Suara notifikasi</p>
                <p class="text-body-sm text-light-on-surface-variant">Putar nada lembut untuk pesan pribadi dan grup</p>
              </div>
              <input type="checkbox" name="notification_sound" value="1" @checked($settings->notification_sound) class="w-5 h-5 rounded border-light-outline-variant text-light-primary">
            </div>
            <div class="py-gutter-md flex flex-col sm:flex-row sm:items-center justify-between gap-gutter-sm">
              <div>
                <p class="text-body-md font-semibold">Pilih nada notifikasi</p>
                <p class="text-body-sm text-light-on-surface-variant">Dengarkan pratinjau sebelum menyimpan</p>
              </div>
              <div class="flex items-center gap-2">
                <select id="sound-type-select" name="notification_sound_type" class="px-3 py-1.5 rounded-md bg-light-surface-container-low border border-light-outline-variant text-body-sm">
                  @foreach([
                    'chime' => 'Chime Lembut',
                    'pop' => 'Pop Ringan',
                    'bell' => 'Lonceng Kantor',
                    'droplet' => 'Tetes Air',
                    'marimba' => 'Marimba',
                    'ding' => 'Ding Singkat',
                  ] as $sKey => $sLabel)
                    <option value="{{ $sKey }}" @selected(($settings->notification_sound_type ?? 'chime') === $sKey)>{{ $sLabel }}</option>
                  @endforeach
                </select>
                <button type="button" onclick="window.previewFloweraSound?.(document.getElementById('sound-type-select').value)"
                        class="px-3 py-1.5 rounded-full bg-light-secondary-container text-light-on-secondary-container text-label-md cursor-pointer shrink-0">
                  Putar
                </button>
              </div>
            </div>
            <div class="py-gutter-md flex items-center justify-between gap-gutter-md">
              <div>
                <p class="text-body-md font-semibold">Status Aplikasi PWA &amp; Push Background</p>
                <p class="text-body-sm text-light-on-surface-variant">Terima notifikasi di atas HP/desktop meski aplikasi ditutup</p>
              </div>
              <button type="button" onclick="window.subscribeFloweraPush?.(true)" class="px-gutter-md py-1.5 rounded-full bg-light-secondary-container text-light-on-secondary-container text-label-md hover:bg-light-surface-variant cursor-pointer shrink-0">
                Aktifkan Push
              </button>
            </div>
            <div class="pt-gutter-md flex justify-end">
              <button type="submit" class="px-gutter-xl py-gutter-sm rounded-full bg-light-primary text-light-on-primary text-label-lg cursor-pointer">Simpan Notifikasi</button>
            </div>
          </form>
        </section>

      @elseif($activeTab === 'perangkat')
        <section class="bg-light-surface-container-lowest dark:bg-dark-surface-container rounded-xl border border-light-outline-variant/60 p-gutter-xl flex flex-col gap-gutter-md">
          <div class="flex items-center justify-between">
            <h2 class="font-headline text-headline-md">Perangkat Tertaut</h2>
            <button type="button" onclick="document.getElementById('link-device-form').toggleAttribute('hidden')" class="px-gutter-lg py-gutter-xs rounded-full bg-light-primary text-light-on-primary text-label-md cursor-pointer">Tautkan perangkat</button>
          </div>

          <form id="link-device-form" hidden method="POST" action="{{ route('settings.devices.link') }}" class="p-gutter-md rounded-lg bg-light-surface-container-low flex flex-col sm:flex-row gap-gutter-sm">
            @csrf
            <input type="text" name="device_name" required placeholder="Nama perangkat (mis. PWA Desktop Kantor)" class="flex-1 px-3 py-2 rounded-md border border-light-outline-variant text-body-sm">
            <select name="device_type" class="px-3 py-2 rounded-md border border-light-outline-variant text-body-sm">
              <option value="pwa_desktop">PWA Desktop</option>
              <option value="browser">Browser</option>
              <option value="mobile">Mobile</option>
            </select>
            <button type="submit" class="px-gutter-md py-2 rounded-full bg-light-primary text-light-on-primary text-label-md cursor-pointer">Tambah</button>
          </form>

          <div class="divide-y divide-light-outline-variant/40 flex flex-col">
            @foreach($linkedDevices as $dev)
              <div class="py-gutter-md flex items-center justify-between">
                <div class="flex items-center gap-gutter-md">
                  <span class="material-symbols-outlined text-[24px] text-light-primary">{{ $dev->device_type === 'mobile' ? 'smartphone' : 'desktop_windows' }}</span>
                  <div>
                    <p class="text-body-md font-semibold">{{ $dev->device_name }}</p>
                    <p class="text-body-sm text-light-on-surface-variant">{{ $dev->ip_address }} • Aktif {{ $dev->last_active_at?->diffForHumans() ?? 'sekarang' }}</p>
                  </div>
                </div>
                <form method="POST" action="{{ route('settings.devices.disconnect', $dev) }}">
                  @csrf @method('DELETE')
                  <button type="submit" class="text-label-md text-light-error hover:underline cursor-pointer">Putuskan</button>
                </form>
              </div>
            @endforeach
          </div>
        </section>

      @elseif($activeTab === 'penyimpanan')
        <section class="bg-light-surface-container-lowest dark:bg-dark-surface-container rounded-xl border border-light-outline-variant/60 p-gutter-xl flex flex-col gap-gutter-md">
          <h2 class="font-headline text-headline-md">Penyimpanan dan Data</h2>
          <div class="p-gutter-md rounded-lg bg-light-surface-container-low flex items-center justify-between">
            <div>
              <p class="text-label-md text-light-on-surface-variant">Total media &amp; dokumen tersimpan</p>
              <p class="font-headline text-headline-md text-light-primary tabular-nums">{{ $storageMb }} MB</p>
            </div>
            <span class="text-label-md text-light-on-surface-variant">{{ $userAttachments->count() }} file</span>
          </div>
          <form method="POST" action="{{ route('settings.storage') }}" class="py-gutter-sm flex items-center justify-between">
            @csrf
            <div>
              <p class="text-body-md font-semibold">Unduh otomatis media di Wi-Fi</p>
              <p class="text-body-sm text-light-on-surface-variant">Foto, dokumen PDF, dan rekaman suara</p>
            </div>
            <div class="flex items-center gap-gutter-md">
              <input type="checkbox" name="auto_download_wifi" value="1" @checked($settings->auto_download_wifi) class="w-5 h-5 rounded border-light-outline-variant text-light-primary">
              <button type="submit" class="px-gutter-md py-1 rounded-full bg-light-primary text-light-on-primary text-label-md cursor-pointer">Simpan</button>
            </div>
          </form>

          @if($userAttachments->isNotEmpty())
            <div class="divide-y divide-light-outline-variant/40">
              @foreach($userAttachments as $att)
                <div class="py-2 flex items-center justify-between text-body-sm">
                  <span class="truncate max-w-xs">{{ $att->attachment_name }}</span>
                  <form method="POST" action="{{ route('settings.storage.delete', $att) }}">
                    @csrf @method('DELETE')
                    <button type="submit" class="text-light-error hover:underline cursor-pointer">Hapus</button>
                  </form>
                </div>
              @endforeach
            </div>
          @endif
        </section>

      @elseif($activeTab === 'bahasa')
        <section class="bg-light-surface-container-lowest dark:bg-dark-surface-container rounded-xl border border-light-outline-variant/60 p-gutter-xl flex flex-col gap-gutter-md">
          <h2 class="font-headline text-headline-md">Bahasa Aplikasi</h2>
          <form method="POST" action="{{ route('settings.language') }}" class="divide-y divide-light-outline-variant/40 flex flex-col">
            @csrf
            <label class="py-gutter-md flex items-center justify-between cursor-pointer">
              <div>
                <p class="text-body-md font-semibold">Bahasa Indonesia</p>
                <p class="text-body-sm text-light-on-surface-variant">Bahasa default tim perusahaan</p>
              </div>
              <input type="radio" name="language" value="id" @checked($settings->language === 'id') class="text-light-primary">
            </label>
            <label class="py-gutter-md flex items-center justify-between cursor-pointer">
              <div>
                <p class="text-body-md font-semibold">English</p>
                <p class="text-body-sm text-light-on-surface-variant">English (US)</p>
              </div>
              <input type="radio" name="language" value="en" @checked($settings->language === 'en') class="text-light-primary">
            </label>
            <div class="pt-gutter-md flex justify-end">
              <button type="submit" class="px-gutter-xl py-gutter-sm rounded-full bg-light-primary text-light-on-primary text-label-lg cursor-pointer">Simpan Bahasa</button>
            </div>
          </form>
        </section>

      @elseif($activeTab === 'bantuan')
        <section class="bg-light-surface-container-lowest dark:bg-dark-surface-container rounded-xl border border-light-outline-variant/60 p-gutter-xl flex flex-col gap-gutter-md">
          <h2 class="font-headline text-headline-md">Pintasan Keyboard &amp; Bantuan</h2>
          <div class="divide-y divide-light-outline-variant/40 flex flex-col">
            <div class="py-gutter-sm flex items-center justify-between">
              <span class="text-body-md">Cari obrolan</span>
              <span class="font-mono text-mono-sm px-gutter-sm py-1 rounded bg-light-surface-container text-light-on-surface">Ctrl + F</span>
            </div>
            <div class="py-gutter-sm flex items-center justify-between">
              <span class="text-body-md">Kirim pesan cepat</span>
              <span class="font-mono text-mono-sm px-gutter-sm py-1 rounded bg-light-surface-container text-light-on-surface">Enter</span>
            </div>
            <div class="py-gutter-md flex items-center justify-between">
              <span class="text-body-md text-light-on-surface-variant">Versi Aplikasi</span>
              <span class="font-mono text-mono-sm">FlowEra PWA v2.4.0</span>
            </div>
          </div>
        </section>
      @endif

    </div>
  </main>
</div>
@endsection

@push('scripts')
<script>
  document.getElementById('settings-search')?.addEventListener('input', (e) => {
    const q = e.target.value.toLowerCase();
    document.querySelectorAll('.setting-nav-item').forEach(el => {
      el.style.display = el.dataset.settingItem.includes(q) ? 'flex' : 'none';
    });
  });
</script>
@endpush
