@extends('layouts.app')
@section('title', 'FlowEra — Panel Admin Kontrol User')

@section('content')
<div class="min-h-screen w-full grid grid-cols-1 lg:grid-cols-[64px_1fr] bg-light-surface dark:bg-dark-surface pb-16 lg:pb-0">
  @include('partials.nav-rail')

  <main class="px-gutter-lg lg:px-gutter-xl py-gutter-xl max-w-7xl w-full mx-auto flex flex-col gap-gutter-xl">
    <header class="flex flex-col sm:flex-row sm:items-center justify-between gap-gutter-md">
      <div>
        <div class="flex items-center gap-gutter-sm mb-1">
          <a href="{{ route('chat.index') }}" class="lg:hidden inline-flex items-center gap-1 text-label-md text-light-primary">
            <span class="material-symbols-outlined text-[18px]">arrow_back</span>
            <span>Kembali ke Chat</span>
          </a>
        </div>
        <h1 class="font-headline text-headline-lg text-light-on-surface dark:text-dark-on-surface">Panel Admin Kontrol User</h1>
        <p class="text-body-md text-light-on-surface-variant">Kelola role, hak akses divisi, persetujuan akun baru, dan pantau aktivitas login tim secara real-time.</p>
      </div>

      <div class="flex flex-wrap items-center gap-gutter-sm">
        <a href="{{ route('admin.muse-workers') }}" class="inline-flex items-center gap-gutter-xs px-gutter-lg py-gutter-md rounded-full bg-light-surface-container text-light-on-surface hover:bg-light-surface-container-high transition-colors">
          <span class="material-symbols-outlined text-[18px]">smart_toy</span>
          <span class="font-body text-label-lg">Pekerja Muse</span>
        </a>
        <a href="{{ route('chat.index') }}" class="inline-flex items-center gap-gutter-xs px-gutter-lg py-gutter-md rounded-full bg-light-secondary-container text-light-on-secondary-container hover:bg-light-surface-variant transition-colors">
          <span class="material-symbols-outlined text-[18px]">chat</span>
          <span class="font-body text-label-lg">Ruang Chat</span>
        </a>
        <button type="button" onclick="document.getElementById('role-division-modal').removeAttribute('hidden')"
                class="inline-flex items-center justify-center gap-gutter-sm px-gutter-lg py-gutter-md rounded-full bg-light-surface-container text-light-on-surface hover:bg-light-surface-container-high transition-colors cursor-pointer">
          <span class="material-symbols-outlined text-[20px]">tune</span>
          <span class="font-body text-label-lg">Kelola Role &amp; Divisi</span>
        </button>
        <button type="button" onclick="document.getElementById('add-user-modal').removeAttribute('hidden')"
                class="inline-flex items-center justify-center gap-gutter-sm px-gutter-lg py-gutter-md rounded-full bg-light-primary text-light-on-primary hover:bg-light-primary-container transition-colors cursor-pointer">
          <span class="material-symbols-outlined text-[20px]">person_add</span>
          <span class="font-body text-label-lg">Tambah pengguna</span>
        </button>
      </div>
    </header>

    <!-- KPI Summary Cards -->
    <section class="grid grid-cols-2 lg:grid-cols-4 gap-gutter-md">
      <div class="p-gutter-lg rounded-lg bg-light-surface-container-lowest dark:bg-dark-surface-container border border-light-outline-variant/60">
        <p class="text-label-md text-light-on-surface-variant">Total Karyawan</p>
        <p class="font-headline text-headline-lg tabular-nums mt-1">{{ $stats['total'] }}</p>
        <p class="text-body-sm text-light-primary mt-1">{{ $stats['divisions'] }} divisi aktif</p>
      </div>
      <div class="p-gutter-lg rounded-lg bg-light-surface-container-lowest dark:bg-dark-surface-container border border-light-outline-variant/60">
        <p class="text-label-md text-light-on-surface-variant">Aktif Online</p>
        <p class="font-headline text-headline-lg text-success tabular-nums mt-1">{{ $stats['online'] }}</p>
        <p class="text-body-sm text-light-on-surface-variant mt-1">Web &amp; PWA Mobile</p>
      </div>
      <div class="p-gutter-lg rounded-lg bg-light-surface-container-lowest dark:bg-dark-surface-container border border-light-outline-variant/60">
        <p class="text-label-md text-light-on-surface-variant">Menunggu Persetujuan</p>
        <p class="font-headline text-headline-lg text-warning tabular-nums mt-1">{{ $stats['pending'] }}</p>
        <p class="text-body-sm text-light-on-surface-variant mt-1">Pendaftaran baru</p>
      </div>
      <div class="p-gutter-lg rounded-lg bg-light-surface-container-lowest dark:bg-dark-surface-container border border-light-outline-variant/60">
        <p class="text-label-md text-light-on-surface-variant">Akun Ditangguhkan</p>
        <p class="font-headline text-headline-lg text-light-error tabular-nums mt-1">{{ $stats['suspended'] }}</p>
        <p class="text-body-sm text-light-on-surface-variant mt-1">Akses dibatasi</p>
      </div>
    </section>

    <!-- Main Grid: User Table + Activity Monitor -->
    <div class="grid grid-cols-1 xl:grid-cols-[1fr_340px] gap-gutter-xl items-start">
      <section class="flex flex-col gap-gutter-md">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-gutter-md">
          <form method="GET" action="{{ route('admin.users') }}" class="w-full sm:w-80">
            <input type="hidden" name="filter" value="{{ $filter }}">
            <div class="relative flex items-center">
              <span aria-hidden="true" class="material-symbols-outlined text-[20px] text-light-on-surface-variant absolute left-gutter-lg pointer-events-none">search</span>
              <input type="search" name="search" value="{{ $search }}" placeholder="Cari nama, email, atau divisi"
                     class="w-full pl-11 pr-gutter-lg py-gutter-sm rounded-full bg-light-surface-container-lowest dark:bg-dark-surface-container border border-light-outline-variant text-body-md outline-none focus:border-light-primary">
            </div>
          </form>

          <div class="flex items-center gap-gutter-sm overflow-x-auto">
            @foreach([
              'all' => 'Semua (' . $stats['total'] . ')',
              'admin' => 'Admin (' . $stats['admins'] . ')',
              'pending' => 'Pending (' . $stats['pending'] . ')',
              'suspended' => 'Suspended (' . $stats['suspended'] . ')',
            ] as $key => $label)
              <a href="{{ route('admin.users', ['filter' => $key, 'search' => $search]) }}"
                 class="px-gutter-md py-gutter-xs rounded-full text-label-md shrink-0 {{ $filter === $key ? 'bg-light-secondary-container text-light-on-secondary-container' : 'bg-light-surface-container text-light-on-surface-variant' }}">
                {{ $label }}
              </a>
            @endforeach
          </div>
        </div>

        <div class="w-full overflow-x-auto rounded-lg border border-light-outline-variant bg-light-surface-container-lowest dark:bg-dark-surface-container">
          <table class="w-full text-left border-collapse">
            <thead class="bg-light-surface-container-low dark:bg-dark-surface-container-high border-b border-light-outline-variant">
              <tr>
                <th class="px-gutter-lg py-gutter-md text-label-md text-light-on-surface-variant">Pengguna</th>
                <th class="px-gutter-lg py-gutter-md text-label-md text-light-on-surface-variant">Role &amp; Akses</th>
                <th class="px-gutter-lg py-gutter-md text-label-md text-light-on-surface-variant">Status</th>
                <th class="px-gutter-lg py-gutter-md text-label-md text-light-on-surface-variant">Aktivitas</th>
                <th class="px-gutter-lg py-gutter-md text-right text-label-md text-light-on-surface-variant">Kontrol</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-light-outline-variant/60">
              @forelse($users as $u)
                <tr class="hover:bg-light-surface-container-low/50">
                  <td class="px-gutter-lg py-gutter-md">
                    <div class="flex items-center gap-gutter-md">
                      @include('partials.avatar', ['url' => $u->avatar_url, 'user_id' => $u->id, 'state' => $u->avatar_state, 'initials' => $u->initials, 'alt' => $u->name, 'class' => 'w-9 h-9 text-label-md'])
                      <div>
                        <p class="text-body-md font-semibold">{{ $u->name }}</p>
                        <p class="text-body-sm text-light-on-surface-variant">{{ $u->email }} • {{ $u->division }}</p>
                      </div>
                    </div>
                  </td>
                  <td class="px-gutter-lg py-gutter-md">
                    <span class="px-gutter-sm py-1 rounded-md bg-light-surface-container text-label-md">{{ $u->role_label }}</span>
                  </td>
                  <td class="px-gutter-lg py-gutter-md">
                    @if($u->status === 'aktif')
                      <span class="px-gutter-sm py-1 rounded-full bg-success-container text-on-success-container text-label-md">Aktif</span>
                    @elseif($u->status === 'pending')
                      <span class="px-gutter-sm py-1 rounded-full bg-warning-container text-on-warning-container text-label-md">Pending</span>
                    @else
                      <span class="px-gutter-sm py-1 rounded-full bg-light-error-container text-light-on-error-container text-label-md">Suspended</span>
                    @endif
                  </td>
                  <td class="px-gutter-lg py-gutter-md text-body-sm text-light-on-surface-variant tabular-nums">
                    {{ $u->is_online ? 'Online sekarang' : ($u->last_seen_at?->diffForHumans() ?? 'Baru daftar') }}
                  </td>
                  <td class="px-gutter-lg py-gutter-md text-right">
                    <div class="inline-flex items-center gap-1 justify-end">
                      @if($u->status === 'pending')
                        <form method="POST" action="{{ route('admin.users.approve', $u) }}">
                          @csrf
                          <button type="submit" class="px-gutter-md py-1 rounded-full bg-light-primary text-light-on-primary text-label-md hover:bg-light-primary-container cursor-pointer">Setujui</button>
                        </form>
                      @endif
                      <button type="button" onclick="openRoleModal({{ $u->id }}, '{{ addslashes($u->name) }}', '{{ $u->role }}', '{{ addslashes($u->division) }}')"
                              class="px-gutter-md py-1 rounded-full bg-light-surface-container text-label-md hover:bg-light-surface-container-high cursor-pointer">Ubah Role</button>
                      @if($u->id !== $currentUser->id)
                        <form method="POST" action="{{ route('admin.users.toggle-suspend', $u) }}">
                          @csrf
                          <button type="submit" class="px-gutter-md py-1 rounded-full {{ $u->status === 'suspended' ? 'bg-success-container text-on-success-container' : 'bg-light-error-container text-light-on-error-container' }} text-label-md cursor-pointer">
                            {{ $u->status === 'suspended' ? 'Aktifkan' : 'Tangguhkan' }}
                          </button>
                        </form>
                      @endif
                    </div>
                  </td>
                </tr>
              @empty
                <tr><td colspan="5" class="p-gutter-xl text-center text-body-md text-light-on-surface-variant">Tidak ada pengguna ditemukan.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </section>

      <!-- Activity Monitor Feed -->
      <aside class="p-gutter-lg rounded-lg bg-light-surface-container-lowest dark:bg-dark-surface-container border border-light-outline-variant/60 flex flex-col gap-gutter-md">
        <div class="flex items-center justify-between">
          <h2 class="font-headline text-headline-sm">Pantau Aktivitas</h2>
          <span class="px-gutter-sm py-0.5 rounded-full bg-success-container text-on-success-container text-label-md">Live</span>
        </div>

        <div class="flex flex-col gap-gutter-md divide-y divide-light-outline-variant/40">
          @foreach($activityLogs as $log)
            <div class="pt-gutter-sm first:pt-0">
              <p class="text-body-md"><span class="font-semibold">{{ $log->actor_name }}</span> {{ $log->action }}</p>
              <p class="font-mono text-mono-sm text-light-on-surface-variant mt-0.5">
                {{ $log->created_at->format('H.i') }} WIB {{ $log->meta ? '• ' . $log->meta : '' }}
              </p>
            </div>
          @endforeach
        </div>
      </aside>
    </div>
  </main>
</div>

<!-- Modal: Tambah Pengguna -->
<div id="add-user-modal" hidden class="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-gutter-lg">
  <form method="POST" action="{{ route('admin.users.store') }}" class="w-full max-w-md bg-light-surface-container-lowest dark:bg-dark-surface-container rounded-xl border border-light-outline-variant shadow-xl p-gutter-xl flex flex-col gap-gutter-md">
    @csrf
    <div class="flex items-center justify-between">
      <h2 class="font-headline text-headline-sm">Tambah Pengguna Baru</h2>
      <button type="button" onclick="document.getElementById('add-user-modal').setAttribute('hidden','')" class="cursor-pointer">
        <span class="material-symbols-outlined text-[20px]">close</span>
      </button>
    </div>
    <input type="text" name="name" required placeholder="Nama lengkap" class="px-3 py-2 rounded-md border border-light-outline-variant">
    <input type="email" name="email" required placeholder="Email kantor (@flowera.id)" class="px-3 py-2 rounded-md border border-light-outline-variant">
    <select name="division" class="px-3 py-2 rounded-md border border-light-outline-variant">
      @foreach($divisions as $div)
        <option value="{{ $div->name }}">{{ $div->name }}</option>
      @endforeach
    </select>
    <select name="role" class="px-3 py-2 rounded-md border border-light-outline-variant">
      @foreach($roles as $r)
        <option value="{{ $r->slug }}">{{ $r->name }}</option>
      @endforeach
    </select>
    <input type="password" name="password" required minlength="8" placeholder="Kata sandi minimal 8 karakter" class="px-3 py-2 rounded-md border border-light-outline-variant">
    <button type="submit" class="px-gutter-xl py-gutter-sm rounded-full bg-light-primary text-light-on-primary text-label-lg cursor-pointer">Simpan Pengguna</button>
  </form>
</div>

<!-- Modal: Ubah Role -->
<div id="role-modal" hidden class="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-gutter-lg">
  <form id="role-form" method="POST" action="" class="w-full max-w-md bg-light-surface-container-lowest dark:bg-dark-surface-container rounded-xl border border-light-outline-variant shadow-xl p-gutter-xl flex flex-col gap-gutter-md">
    @csrf
    <div class="flex items-center justify-between">
      <h2 id="role-modal-title" class="font-headline text-headline-sm">Ubah Role</h2>
      <button type="button" onclick="document.getElementById('role-modal').setAttribute('hidden','')" class="cursor-pointer">
        <span class="material-symbols-outlined text-[20px]">close</span>
      </button>
    </div>
    <select id="role-select" name="role" class="px-3 py-2 rounded-md border border-light-outline-variant">
      @foreach($roles as $r)
        <option value="{{ $r->slug }}">{{ $r->name }}</option>
      @endforeach
    </select>
    <select id="division-select" name="division" class="px-3 py-2 rounded-md border border-light-outline-variant">
      @foreach($divisions as $div)
        <option value="{{ $div->name }}">{{ $div->name }}</option>
      @endforeach
    </select>
    <button type="submit" class="px-gutter-xl py-gutter-sm rounded-full bg-light-primary text-light-on-primary text-label-lg cursor-pointer">Simpan Perubahan</button>
  </form>
</div>

<!-- Modal: Kelola Role & Divisi -->
<div id="role-division-modal" hidden class="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-gutter-lg">
  <div class="w-full max-w-2xl bg-light-surface-container-lowest dark:bg-dark-surface-container rounded-xl border border-light-outline-variant shadow-xl p-gutter-xl flex flex-col gap-gutter-lg max-h-[85vh] overflow-y-auto">
    <div class="flex items-center justify-between">
      <h2 class="font-headline text-headline-sm">Kelola Role &amp; Divisi</h2>
      <button type="button" onclick="document.getElementById('role-division-modal').setAttribute('hidden','')" class="cursor-pointer">
        <span class="material-symbols-outlined text-[20px]">close</span>
      </button>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-gutter-lg">
      <!-- Role Section -->
      <div class="flex flex-col gap-gutter-md">
        <h3 class="text-title-md font-semibold">Daftar Role</h3>
        <form method="POST" action="{{ route('admin.roles.store') }}" class="flex gap-2">
          @csrf
          <input type="text" name="name" required placeholder="Nama role baru..." class="flex-1 px-3 py-2 rounded-md border border-light-outline-variant text-body-sm">
          <button type="submit" class="px-gutter-md py-2 rounded-full bg-light-primary text-light-on-primary text-label-md cursor-pointer">Tambah</button>
        </form>
        <div class="divide-y divide-light-outline-variant/40 border rounded-lg border-light-outline-variant/60">
          @foreach($roles as $r)
            <div class="px-3 py-2 flex items-center justify-between text-body-sm">
              <div>
                <p class="font-semibold">{{ $r->name }}</p>
                <p class="text-light-on-surface-variant font-mono text-mono-sm">{{ $r->slug }}</p>
              </div>
              @if(!$r->is_system)
                <form method="POST" action="{{ route('admin.roles.destroy', $r) }}" onsubmit="return confirm('Hapus role {{ $r->name }}?')">
                  @csrf @method('DELETE')
                  <button type="submit" class="text-light-error hover:underline text-label-md cursor-pointer">Hapus</button>
                </form>
              @else
                <span class="text-label-sm text-light-on-surface-variant">Sistem</span>
              @endif
            </div>
          @endforeach
        </div>
      </div>

      <!-- Division Section -->
      <div class="flex flex-col gap-gutter-md">
        <h3 class="text-title-md font-semibold">Daftar Divisi</h3>
        <form method="POST" action="{{ route('admin.divisions.store') }}" class="flex gap-2">
          @csrf
          <input type="text" name="name" required placeholder="Nama divisi baru..." class="flex-1 px-3 py-2 rounded-md border border-light-outline-variant text-body-sm">
          <button type="submit" class="px-gutter-md py-2 rounded-full bg-light-primary text-light-on-primary text-label-md cursor-pointer">Tambah</button>
        </form>
        <div class="divide-y divide-light-outline-variant/40 border rounded-lg border-light-outline-variant/60">
          @foreach($divisions as $div)
            <div class="px-3 py-2 flex items-center justify-between text-body-sm">
              <span class="font-semibold">{{ $div->name }}</span>
              <form method="POST" action="{{ route('admin.divisions.destroy', $div) }}" onsubmit="return confirm('Hapus divisi {{ $div->name }}?')">
                @csrf @method('DELETE')
                <button type="submit" class="text-light-error hover:underline text-label-md cursor-pointer">Hapus</button>
              </form>
            </div>
          @endforeach
        </div>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
  function openRoleModal(userId, name, role, division) {
    document.getElementById('role-form').action = `/admin/users/${userId}/role`;
    document.getElementById('role-modal-title').textContent = `Ubah Role: ${name}`;
    document.getElementById('role-select').value = role;
    document.getElementById('division-select').value = division;
    document.getElementById('role-modal').removeAttribute('hidden');
  }
</script>
@endpush
