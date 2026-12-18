@extends('layouts.app')
@section('title', 'FlowEra — Buat Grup Baru')

@section('content')
<form method="POST" action="{{ route('groups.store') }}" class="min-h-screen w-full grid grid-cols-1 lg:grid-cols-[64px_380px_1fr] bg-light-surface-container-lowest dark:bg-dark-surface">
  @csrf
  @include('partials.nav-rail', ['hideMobileBottomNav' => true])

  <!-- Left Pane: Pilih Anggota Grup -->
  <section class="flex flex-col border-r border-light-outline-variant/60 dark:border-dark-outline-variant/60 bg-light-surface-container-lowest dark:bg-dark-surface-container-low">
    <header class="px-gutter-lg py-gutter-lg border-b border-light-outline-variant/60 flex items-center gap-gutter-md">
      <a href="{{ route('chat.index') }}" aria-label="Kembali ke Chat" class="w-9 h-9 rounded-full text-light-on-surface dark:text-dark-on-surface hover:bg-light-surface-container flex items-center justify-center">
        <span class="material-symbols-outlined text-[20px]">arrow_back</span>
      </a>
      <div>
        <h1 class="font-headline text-headline-sm text-light-on-surface dark:text-dark-on-surface">Grup baru</h1>
        <p class="text-body-sm text-light-on-surface-variant">Pilih anggota tim perusahaan</p>
      </div>
    </header>

    <div id="selected-chips" class="p-gutter-lg border-b border-light-outline-variant/40 flex flex-wrap gap-gutter-sm min-h-[56px]">
      <span class="text-body-sm text-light-on-surface-variant" id="chips-empty">Belum ada anggota dipilih</span>
    </div>

    <div class="flex-1 divide-y divide-light-outline-variant/40 overflow-y-auto max-h-[60vh] lg:max-h-none">
      @foreach($users as $member)
        <label class="px-gutter-lg py-gutter-md flex items-center justify-between hover:bg-light-surface-container-low/60 cursor-pointer">
          <div class="flex items-center gap-gutter-md">
@include('partials.avatar', ['url' => $member->avatar_url, 'user_id' => $member->id, 'state' => $member->avatar_state, 'initials' => $member->initials, 'alt' => $member->name, 'class' => 'w-10 h-10 text-label-lg'])
            <div>
              <p class="text-body-md text-light-on-surface dark:text-dark-on-surface font-semibold">{{ $member->name }}</p>
              <p class="text-body-sm text-light-on-surface-variant">{{ $member->division }} {{ $member->job_title ? '• ' . $member->job_title : '' }}</p>
            </div>
          </div>
          <input type="checkbox" name="members[]" value="{{ $member->id }}" data-name="{{ $member->name }}"
                 class="member-checkbox w-5 h-5 rounded border-light-outline-variant text-light-primary focus:ring-light-primary">
        </label>
      @endforeach
    </div>
  </section>

  <!-- Right Pane: Detail Nama, Ikon & Izin Grup Baru -->
  <main class="flex flex-col items-center justify-center bg-light-surface-container-low dark:bg-dark-surface p-gutter-lg lg:p-gutter-xl">
    <div class="w-full max-w-lg bg-light-surface-container-lowest dark:bg-dark-surface-container rounded-xl border border-light-outline-variant/60 p-gutter-xl flex flex-col gap-gutter-lg shadow-sm">
      @if($errors->any())
        <div class="p-gutter-md rounded-lg bg-light-error-container text-light-on-error-container text-body-sm">
          {{ $errors->first() }}
        </div>
      @endif

      <div class="flex items-center gap-gutter-lg">
        <div class="w-20 h-20 rounded-full bg-light-secondary-container text-light-primary flex items-center justify-center shrink-0">
          <span class="material-symbols-outlined text-[32px]">groups</span>
        </div>
        <div class="flex-1">
          <label class="flex flex-col gap-gutter-xs">
            <span class="font-body text-label-md text-light-on-surface dark:text-dark-on-surface">Subjek / Nama grup</span>
            <input type="text" name="name" value="{{ old('name') }}" required placeholder="Contoh: Sprint Desain Q4"
                   class="w-full px-gutter-lg py-gutter-md rounded-md bg-light-surface-container-lowest dark:bg-dark-surface border border-light-outline-variant text-body-md text-light-on-surface dark:text-dark-on-surface focus:border-light-primary outline-none">
          </label>
        </div>
      </div>

      <label class="flex flex-col gap-gutter-xs">
        <span class="font-body text-label-md text-light-on-surface dark:text-dark-on-surface">Deskripsi grup (opsional)</span>
        <textarea name="description" rows="2" placeholder="Tujuan koordinasi grup..."
                  class="w-full px-gutter-lg py-gutter-sm rounded-md bg-light-surface-container-lowest dark:bg-dark-surface border border-light-outline-variant text-body-md text-light-on-surface dark:text-dark-on-surface focus:border-light-primary outline-none">{{ old('description') }}</textarea>
      </label>

      <div class="divide-y divide-light-outline-variant/40 flex flex-col">
        <div class="py-gutter-md flex items-center justify-between gap-gutter-md">
          <div>
            <p class="text-body-md text-light-on-surface dark:text-dark-on-surface font-semibold">Pesan sementara grup</p>
            <p class="text-body-sm text-light-on-surface-variant">Durasi otomatis pesan terhapus</p>
          </div>
          <select name="disappearing_timer" class="px-gutter-md py-gutter-xs rounded-md bg-light-surface-container-low border border-light-outline-variant text-body-sm">
            <option value="off">Mati</option>
            <option value="24h">24 jam</option>
            <option value="7d">7 hari</option>
            <option value="90d">90 hari</option>
          </select>
        </div>
        <div class="py-gutter-md flex items-center justify-between">
          <div>
            <p class="text-body-md text-light-on-surface dark:text-dark-on-surface font-semibold">Izin anggota baru</p>
            <p class="text-body-sm text-light-on-surface-variant">Semua anggota dapat mengirim pesan &amp; file</p>
          </div>
          <input type="checkbox" name="members_can_send" value="1" checked class="w-5 h-5 rounded border-light-outline-variant text-light-primary focus:ring-light-primary">
        </div>
      </div>

      <button type="submit" class="w-full inline-flex items-center justify-center gap-gutter-sm px-gutter-xl py-gutter-md rounded-full bg-light-primary text-light-on-primary hover:bg-light-primary-container transition-colors cursor-pointer">
        <span class="material-symbols-outlined text-[20px]">check</span>
        <span class="font-body text-label-lg">Buat Grup Sekarang</span>
      </button>
    </div>
  </main>
</form>
@endsection

@push('scripts')
<script>
  const checkboxes = document.querySelectorAll('.member-checkbox');
  const chipsBox = document.getElementById('selected-chips');
  const emptyLabel = document.getElementById('chips-empty');

  function renderChips() {
    chipsBox.querySelectorAll('.chip-item').forEach(el => el.remove());
    let count = 0;
    checkboxes.forEach(cb => {
      if (cb.checked) {
        count++;
        const chip = document.createElement('span');
        chip.className = 'chip-item inline-flex items-center gap-gutter-xs pl-gutter-md pr-gutter-sm py-gutter-xs rounded-full bg-light-surface-container-low border border-light-outline-variant text-light-on-surface text-label-md';
        chip.textContent = cb.dataset.name + ' ';
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'w-4 h-4 rounded-full text-light-on-surface-variant cursor-pointer';
        btn.innerHTML = '<span class="material-symbols-outlined text-[14px]">close</span>';
        btn.onclick = () => { cb.checked = false; renderChips(); };
        chip.appendChild(btn);
        chipsBox.appendChild(chip);
      }
    });
    emptyLabel.style.display = count === 0 ? 'inline' : 'none';
  }

  checkboxes.forEach(cb => cb.addEventListener('change', renderChips));
</script>
@endpush
